<?php
namespace App\Jobs\Envio;

use App\Exceptions\ExportPgdException;
use App\Jobs\Envio\ExportarItemJob;
use App\Jobs\Envio\Resources\ParticipanteResource;
use App\Models\Usuario;
use App\Repository\Interfaces\EnvioRepositoryInterface;
use App\Repository\UsuarioRepository;
use App\Services\API_PGD\PgdService;
use Illuminate\Http\Resources\Json\JsonResource;

class ExportarParticipanteJob extends ExportarItemJob
{
    protected ?string $matriculaParticipante = null;

    protected ?string $codUnidadeAutorizadora = null;

    public function __construct(
        string $tenantId,
        string $id,
        string $origem = '',
        ?string $matriculaParticipante = null,
        ?string $codUnidadeAutorizadora = null,
    ) {
        $this->matriculaParticipante = $matriculaParticipante !== null && $matriculaParticipante !== ''
            ? $matriculaParticipante
            : null;
        $this->codUnidadeAutorizadora = filled($codUnidadeAutorizadora)
            ? (string) $codUnidadeAutorizadora
            : null;
        parent::__construct($tenantId, $id, $origem);
    }

    public static function getDescricao(): string
    {
        return 'Enviar Participante para API';
    }

    public function getRepository(): EnvioRepositoryInterface
    {
        return app(UsuarioRepository::class);
    }

    public function getModelParaEnvio(): ?Usuario
    {
        $usuario = parent::getModelParaEnvio();

        if (!$usuario) {
            throw new ExportPgdException("Usuário inválido ou sem lotação", $this->id);
        }

        if (!$usuario instanceof Usuario) {
            throw new ExportPgdException("Usuário inválido ou sem lotação", $this->id);
        }

        return $usuario;
    }

    public function getResource($model): ParticipanteResource
    {
        return new ParticipanteResource($model, $this->codUnidadeAutorizadora);
    }

    public function enviar(JsonResource $resource): bool {
        return $this->pgdService->enviarParticipante(
                $this->tenantId,
                $resource
        );
    }

    public function tag() {
        return 'Participante';
    }

    protected function logItemLabel(): string
    {
        if ($this->matriculaParticipante !== null) {
            return 'Participante #'.$this->matriculaParticipante;
        }

        if (tenancy()->initialized) {
            $usuario = $this->getRepository()->findById($this->id);
            if ($usuario instanceof Usuario) {
                return $usuario->identificacaoEnvio();
            }
        }

        return 'Participante';
    }

    public function tags()
    {
        $tags = [$this->tenantId];

        if ($this->matriculaParticipante !== null) {
            $tags[] = $this->matriculaParticipante;
        } else {
            $tags[] = $this->id;
        }

        return array_merge($tags, $this->tagsTentativa());
    }

    public function getCodUnidadeAutorizadora(): ?string
    {
        return $this->codUnidadeAutorizadora;
    }

    protected function criarJobReagendado(int $execucoes): static
    {
        $job = new static(
            $this->tenantId,
            $this->id,
            $this->origem,
            $this->matriculaParticipante,
            $this->codUnidadeAutorizadora,
        );
        $job->definirReagendamento($execucoes);

        return $job;
    }
}
