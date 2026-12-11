<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\DB;

class DatabaseCapabilities
{
    /**
     * Verifica se o banco suporta FULLTEXT em InnoDB (driver + versão).
     * Usar na migration para decidir se cria o índice.
     */
    public static function suportaFullText(): bool
    {
        $driver = DB::connection()->getDriverName();

        if (!in_array($driver, ['mysql', 'mariadb'], true)) {
            return false;
        }

        $version = DB::connection()->getPdo()->getAttribute(\PDO::ATTR_SERVER_VERSION);

        if (stripos($version, 'MariaDB') !== false) {
            // Formatos possíveis:
            // "11.4.2-MariaDB-..."
            // "5.5.5-10.6.12-MariaDB" (MySQL compat prefix)
            // "10.6.12.1-MariaDB-1:10.6.12+maria~..."
            preg_match_all('/(\d+(?:\.\d+)+)/', $version, $matches);
            $versions = $matches[1] ?? [];

            // Pega a maior versão encontrada (descarta o falso 5.5.5)
            usort($versions, 'version_compare');
            $mariaVersion = end($versions) ?: '0.0.0';

            return version_compare($mariaVersion, '10.0.5', '>=');
        }

        preg_match('/(\d+(?:\.\d+)+)/', $version, $matches);
        $mysqlVersion = $matches[1] ?? '0.0.0';

        return version_compare($mysqlVersion, '5.6.0', '>=');
    }

    /**
     * Verifica se um índice fulltext específico existe na tabela.
     * Usar no repository para decidir se aplica whereFullText ou LIKE.
     */
    public static function existeIndiceFullText(string $tabela, string $nomeIndice): bool
    {
        $driver = DB::connection()->getDriverName();

        if (!in_array($driver, ['mysql', 'mariadb'], true)) {
            return false;
        }

        $database = DB::connection()->getDatabaseName();

        $result = DB::select(
            "SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND INDEX_NAME = ? AND INDEX_TYPE = 'FULLTEXT' LIMIT 1",
            [$database, $tabela, $nomeIndice]
        );

        return !empty($result);
    }
}
