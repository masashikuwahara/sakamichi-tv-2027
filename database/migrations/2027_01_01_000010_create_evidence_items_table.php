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
CREATE TABLE `evidence_items` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `source_record_version_id` BIGINT UNSIGNED NULL,
  `url` VARCHAR(2048) NOT NULL,
  `evidence_kind` ENUM('appearance','broadcast','first_air','rerun','membership','crown','role','performance','other') NOT NULL,
  `source_class` ENUM('group_official','broadcaster','program_official','epg','official_sns','official_video','other') NOT NULL,
  `observed_at` DATETIME(6) NOT NULL,
  `published_at` DATETIME(6) NULL,
  `excerpt_or_note` TEXT NULL,
  `created_at` DATETIME(6) NOT NULL,
  `updated_at` DATETIME(6) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `ix_evidence_items_1` (`observed_at`),
  CONSTRAINT `fk_evidence_items_1` FOREIGN KEY (`source_record_version_id`) REFERENCES `source_record_versions` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    }

    public function down(): void
    {
        DB::connection($this->getConnection())->statement('DROP TABLE `evidence_items`');
    }
};
