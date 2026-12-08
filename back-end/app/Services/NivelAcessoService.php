<?php

namespace App\Services;
use App\Services\ServiceBase;
use Illuminate\Support\Facades\DB;
use App\Models\Perfil;
use App\Repository\PerfilRepository;

class NivelAcessoService extends ServiceBase{
  
  const PERFIL_DESENVOLVEDOR = 0;
  const PERFIL_ADMINISTRADOR = 1;

  const PERFIL_ADMINISTRADOR_NEGOCIAL = 2;
  const PERFIL_CHEFIA = 3;
  const PERFIL_PARTICIPANTE = 5;
  const PERFIL_COLABORADOR = 6;
  const PERFIL_CONSULTA = 7;


  static function getPerfilDesenvolvedor(): ?Perfil {
      return app(PerfilRepository::class)->findByNivel(self::PERFIL_DESENVOLVEDOR);
  }

  static function getPerfilAdministradorGeral(): ?Perfil {
    return app(PerfilRepository::class)->findByNivel(self::PERFIL_ADMINISTRADOR);
  }
  static function getPerfilChefia(): ?Perfil {
    return app(PerfilRepository::class)->findByNivel(self::PERFIL_CHEFIA);
  }
  static function getPerfilAdministrador(): ?Perfil {
    return app(PerfilRepository::class)->findByNivel(self::PERFIL_ADMINISTRADOR_NEGOCIAL);
  }
  static function getPerfilParticipante(): ?Perfil {
    return app(PerfilRepository::class)->findByNivel(self::PERFIL_PARTICIPANTE);
  }

  static function getPerfilColaborador(): ?Perfil {
    return app(PerfilRepository::class)->findByNivel(self::PERFIL_COLABORADOR);
  }

  static function getPerfilConsulta(): ?Perfil {
    return app(PerfilRepository::class)->findByNivel(self::PERFIL_CONSULTA);
  }
}
