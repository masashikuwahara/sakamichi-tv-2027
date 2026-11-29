<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        $db = DB::connection($this->getConnection());
        $db->statement(<<<'SQL'
CREATE TABLE `source_definitions` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(64) NOT NULL,
  `source_type` ENUM('group_official','broadcaster','program_official','epg','official_sns','official_video','manual','other') NOT NULL,
  `base_url` VARCHAR(2048) NULL,
  `collector_class` VARCHAR(255) NULL,
  `enabled` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `settings_json` JSON NULL,
  `notes` TEXT NULL,
  `created_at` DATETIME(6) NOT NULL,
  `updated_at` DATETIME(6) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_source_definitions_1` (`code`),
  CONSTRAINT `ck_source_definitions_enabled` CHECK (enabled IN (0,1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    }

    public function down(): void
    {
        DB::connection($this->getConnection())->statement('DROP TABLE `source_definitions`');
    }
};
