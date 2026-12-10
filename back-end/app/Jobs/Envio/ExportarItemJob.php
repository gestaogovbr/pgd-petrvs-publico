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
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * @phpstan-consistent-constructor
 */
abstract class ExportarItemJob implements ShouldQueue
{
    use Batchable, Dispatchable, InteractsWithQueue, Queueable;

    protected $timestamp = null;

    private const TIMEOUT_SEGUNDOS = 30;

    public int $timeout = self::TIMEOUT_SEGUNDOS;
    public int $tries = 1;

    protected ?PgdService $pgdService;

    private const MENSAGEM_ERRO_ENVIO = 'Erro no envio!';
    private const MENSAGEM_TIMEOUT_ENVIO = 'Tempo de envio excedido';

    private bool $agendamentoPersistido = false;

    /*
        @tenantId: ID do Tenant
        @id: ID do item a ser exportado
        @timestamp: Timestamp do agendamento. Usado para evitar envio de itens defasados
    */
    public function __construct(protected string $tenantId, protected string $id, protected $origem = '')
    {
        $this->queue = 'pgd_queue';
        $this->connection = 'rabbitmq';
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

    protected function logInfo(string $message) {
        Log::info("ENVIO [{$this->tenantId}] ".$this->logItemLabel()." - {$message}".($this->origem ? " (Origem: {$this->origem})" : ''));
    }

    protected function logError(string $message) {
        Log::error("ENVIO [{$this->tenantId}] ".$this->logItemLabel()." - {$message}".($this->origem ? " (Origem: {$this->origem})" : ''));
    }

    public function handle(PgdService $pgdService)
    {
        $this->pgdService = $pgdService;
        $this->initializeTenantContext();
        $this->aoIniciarProcessamento();
        $this->persistirAgendamento();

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
            $this->falharEnvio($e->getMessage(), $e);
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

    public function tags()
    {
        return [
            $this->tenantId,
            $this->id,
        ];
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
