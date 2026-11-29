<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        $db = DB::connection($this->getConnection());
        if (!in_array($db->getDriverName(), ['mysql', 'mariadb'], true)) {
            throw new RuntimeException('MySQL or MariaDB is required.');
        }
        $version = (string) $db->selectOne('SELECT VERSION() AS version')->version;
        $maria = stripos($version, 'MariaDB') !== false;
        $parsed = preg_replace('/^5\.5\.5-(?=\d+\.\d+\.\d+-MariaDB)/i', '', $version);
        if (!preg_match('/^(\d+\.\d+\.\d+)/', $parsed, $match) ||
            version_compare($match[1], $maria ? '10.4.0' : '8.0.16', '<')) {
            throw new RuntimeException('Unsupported database version: '.$version);
        }
        $checks = $db->selectOne('SELECT @@SESSION.foreign_key_checks AS fk, @@SESSION.sql_mode AS sql_mode');
        if ((int) $checks->fk !== 1 || !preg_match('/(?:^|,)(STRICT_TRANS_TABLES|STRICT_ALL_TABLES)(?:,|$)/', $checks->sql_mode)) {
            throw new RuntimeException('Foreign key checks and strict SQL mode must be enabled.');
        }
        if ($maria && (int) $db->selectOne('SELECT @@SESSION.check_constraint_checks AS enabled')->enabled !== 1) {
            throw new RuntimeException('MariaDB check_constraint_checks must be enabled.');
        }
        $db->statement(<<<'SQL'
CREATE TABLE `groups` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(32) NOT NULL,
  `name` VARCHAR(100) NOT NULL,
  `color` CHAR(7) NULL,
  `active_from` DATETIME(6) NULL,
  `active_to` DATETIME(6) NULL,
  `notes` TEXT NULL,
  `created_at` DATETIME(6) NOT NULL,
  `updated_at` DATETIME(6) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_groups_1` (`code`),
  CONSTRAINT `ck_groups_period` CHECK (active_to IS NULL OR active_from IS NULL OR active_from < active_to)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    }

    public function down(): void
    {
        DB::connection($this->getConnection())->statement('DROP TABLE `groups`');
    }
};
