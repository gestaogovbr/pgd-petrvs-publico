<?php

namespace App\Jobs\Envio;

use App\Exceptions\EnvioInsucessoException;
use App\Exceptions\ExportPgdException;
use App\Exceptions\TokenPgdException;
use App\Models\PlanoEntrega;
use App\Models\PlanoTrabalho;
use App\Models\Usuario;
use App\Repository\Interfaces\EnvioRepositoryInterface;
use App\Services\API_PGD\PgdService;
use Carbon\Carbon;
use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\TimeoutExceededException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * @phpstan-consistent-constructor
 */
abstract class ExportarItemJob implements ShouldQueue
{
    use Batchable, Dispatchable, InteractsWithQueue, Queueable;

    /** Conexão e fila dedicadas aos envios à API PGD. */
    public const CONEXAO_ENVIO = 'rabbitmq';
    public const FILA_ENVIO = 'pgd_queue';

    protected $timestamp = null;

    private const TIMEOUT_SEGUNDOS = 30;
    private const CIRCUIT_BREAKER_TIMEOUT_SEGUNDOS = 1800;
    private const REAGENDAMENTO_DELAY_SEGUNDOS = 1800;
    private const MAX_EXECUCOES = 10;
    private const CACHE_KEY_API_DOWN = 'api_down';
    private const QUEUE_ENVIO_RETRY = 'pgd_queue_retry';

    public int $timeout = self::TIMEOUT_SEGUNDOS;
    public int $tries = 1;
    public bool $reagendado = false;
    protected int $execucoes = 1;

    protected ?PgdService $pgdService;

    private const MENSAGEM_ERRO_ENVIO = 'Erro no envio!';
    private const MENSAGEM_TIMEOUT_ENVIO = 'Tempo de envio excedido';
    private const MENSAGEM_REAGENDAMENTO_API_INDISPONIVEL = 'Tentativa de envio reagendada devido API estar indisponível';
    private const MENSAGEM_NOVA_TENTATIVA = 'nova tentativa em 30 minutos';
    private const MENSAGEM_TIMEOUT_REAGENDAMENTO = 'Timeout excedido. Nova tentativa em 30 minutos';
    private const MENSAGEM_LIMITE_TENTATIVAS = 'Limite de tentativas de envio atingido. Sem novo reagendamento.';

    private bool $agendamentoPersistido = false;

    /*
        @tenantId: ID do Tenant
        @id: ID do item a ser exportado
        @timestamp: Timestamp do agendamento. Usado para evitar envio de itens defasados
    */
    public function __construct(protected string $tenantId, protected string $id, protected $origem = '')
    {
        $this->queue = self::FILA_ENVIO;
        $this->connection = self::CONEXAO_ENVIO;
        $this->timestamp = Carbon::now();

        if (tenancy()->initialized) {
            $this->persistirAgendamento();
        }
    }

    private function persistirAgendamento(): void
    {
        if ($this->agendamentoPersistido) {
            return;
        }

        $model = $this->getRepository()->findById($this->id);
        if ($model !== null) {
            $this->getRepository()->agendarEnvio($model, $this->timestamp);
            $this->agendamentoPersistido = true;
        }
    }

    public function getModel(): ?Model {
        return $this->getRepository()->findById($this->id);
    }

    public function getModelParaEnvio(): ?Model {
        return $this->getRepository()->findOneParaEnvio($this->id);
    }

    /**
     * Gancho executado no início do processamento, com o tenant já inicializado e
     * ANTES de o item ser lido para envio.
     */
    protected function aoIniciarProcessamento(): void
    {
    }

    abstract public function getRepository(): EnvioRepositoryInterface;

    abstract public function getResource($model): JsonResource;

    abstract public function tag();

    protected function logItemLabel(): string
    {
        return $this->tag().' #'.$this->id;
    }

    protected function logSuffix(): string
    {
        $parts = [];

        if ($this->origem) {
            $parts[] = "Origem: {$this->origem}";
        }

        $parts[] = "Tentativa: {$this->execucoes}";

        return ' ('.implode(', ', $parts).')';
    }

    protected function logInfo(string $message) {
        Log::info("ENVIO [{$this->tenantId}] ".$this->logItemLabel()." - {$message}".$this->logSuffix());
    }

    protected function logError(string $message) {
        Log::error("ENVIO [{$this->tenantId}] ".$this->logItemLabel()." - {$message}".$this->logSuffix());
    }

    public function handle(PgdService $pgdService)
    {
        $this->pgdService = $pgdService;
        $this->initializeTenantContext();
        $this->aoIniciarProcessamento();
        $this->persistirAgendamento();

        if (Cache::get(self::CACHE_KEY_API_DOWN)) {
            $this->insucesso(self::MENSAGEM_REAGENDAMENTO_API_INDISPONIVEL);
            if ($this->reagendar()) {
                $this->logInfo(self::MENSAGEM_NOVA_TENTATIVA);
            }
            return;
        }

        $this->logInfo("INICIADO");

        $model = null;

        try{
            $model = $this->getModelParaEnvio();

            if (!$model) {
                $this->logInfo("Item não encontrado para envio.");
                return;
            }

            $dataAgendamentoEnvio = $model->getAttribute('data_agendamento_envio');
            if ($this->timestamp && $dataAgendamentoEnvio instanceof Carbon && $this->timestamp->lt($dataAgendamentoEnvio)) {
                $this->logInfo("Ignorando envio defasado.");
                return;
            }

            $this->getRepository()->garantirCodUnidadeAutorizadora($model, $this->tenantId);

            $resource = $this->getResource($model);

            $this->registrarTentativa($model);

            //$this->logInfo("ENVIANDO");

            $success = $this->enviar($resource);

            if ($success) {
                $this->sucesso();
            } else {
                $this->falharEnvio(self::MENSAGEM_ERRO_ENVIO);
            }

            unset($resource);

        } catch (EnvioInsucessoException $e) {
            throw $e;
        } catch(TokenPgdException $e) {
            Cache::put(self::CACHE_KEY_API_DOWN, true, self::CIRCUIT_BREAKER_TIMEOUT_SEGUNDOS);
            $this->insucesso($e->getMessage());
            if ($this->reagendar()) {
                $this->logInfo(self::MENSAGEM_NOVA_TENTATIVA);
            }
            return;
        } catch(Throwable $exception) {
            $this->logError($exception->getmessage());
            throw $exception;
        }
    }

    abstract public function enviar(JsonResource $resource): bool;

    public function registrarTentativa(Model $model): void
    {
        $this->getRepository()->registrarTentativa($model);
    }

    public function sucesso() {
        $model = $this->getModel();
        if ($model === null) {
            $this->logError('Modelo não encontrado ao registrar sucesso de envio.');
            return;
        }

        $this->getRepository()->registrarSucesso($model);

        $this->logInfo("SUCESSO");
    }

    public function insucesso($message) {
        $this->logError($message);

        $model = $this->getModel() ?? $this->getRepository()->findById($this->id);
        if ($model === null) {
            return;
        }

        $this->getRepository()->registrarInsucesso($model, $message);
    }

    /**
     * Interrompe a cadeia de envio após registrar o insucesso, para o próximo job não ser despachado.
     */
    private function falharEnvio(string $mensagem, ?Throwable $previous = null): never
    {
        $this->insucesso($mensagem);

        throw new EnvioInsucessoException($mensagem, 0, $previous);
    }

    protected function tagsTentativa(): array
    {
        $tags = ['Execução '.$this->execucoes];

        if ($this->reagendado) {
            $tags[] = 'Reagendado';
        }

        return $tags;
    }

    public function tags()
    {
        return array_merge([
            $this->tenantId,
            $this->id,
        ], $this->tagsTentativa());
    }

    public function failed(?Throwable $exception): void {
        $this->initializeTenantContext();

        if ($exception instanceof EnvioInsucessoException) {
            return;
        }

        if ($exception instanceof TimeoutExceededException) {
            if ($this->envioJaRegistradoNestaTentativa()) {
                return;
            }

            $this->insucesso($exception->getMessage() ?: self::MENSAGEM_TIMEOUT_ENVIO);
            if ($this->reagendar()) {
                $this->logInfo(self::MENSAGEM_TIMEOUT_REAGENDAMENTO);
            }
            return;
        }

        if ($exception instanceof ExportPgdException) {
            $model = $this->getModel() ?? $this->getRepository()->findById($this->id);
            if ($model !== null) {
                $this->getRepository()->registrarConclusao($model, $exception->getMessage());
            }

            return;
        }

        $this->insucesso($exception?->getMessage() ?? 'Falha desconhecida no envio');
    }

    public function reagendar(): bool
    {
        if ($this->execucoes >= self::MAX_EXECUCOES) {
            $this->logInfo(self::MENSAGEM_LIMITE_TENTATIVAS);
            return false;
        }

        $job = $this->criarJobReagendado($this->execucoes + 1);
        $job->queue = self::QUEUE_ENVIO_RETRY;

        dispatch($job)
            ->delay(now()->addSeconds(self::REAGENDAMENTO_DELAY_SEGUNDOS))
            ->onConnection(self::CONEXAO_ENVIO)
            ->onQueue(self::QUEUE_ENVIO_RETRY);

        return true;
    }

    protected function criarJobReagendado(int $execucoes): static
    {
        $job = new static($this->tenantId, $this->id, $this->origem);
        $job->definirReagendamento($execucoes);

        return $job;
    }

    protected function definirReagendamento(int $execucoes): void
    {
        $this->execucoes = $execucoes;
        $this->reagendado = true;
    }

    public function getExecucoes(): int
    {
        return $this->execucoes;
    }

    private function envioJaRegistradoNestaTentativa(): bool
    {
        $model = $this->getModel() ?? $this->getRepository()->findById($this->id);
        if ($model === null) {
            return false;
        }

        $dataEnvio = $model->getAttribute('data_envio_api_pgd');
        if ($dataEnvio === null) {
            return false;
        }

        $dataEnvio = $dataEnvio instanceof Carbon ? $dataEnvio : Carbon::parse($dataEnvio);

        if (!$this->timestamp instanceof Carbon) {
            return true;
        }

        return $dataEnvio->greaterThanOrEqualTo($this->timestamp);
    }

    protected function initializeTenantContext(): void
    {
        $tenant = tenancy()->find($this->tenantId);
        if ($tenant === null) {
            return;
        }

        $tenantKey = (string) $tenant->getTenantKey();

        if (tenancy()->initialized && (string) tenant()->getTenantKey() === $tenantKey) {
            return;
        }

        if (tenancy()->initialized) {
            tenancy()->end();
        }

        tenancy()->initialize($tenant);
    }
}
