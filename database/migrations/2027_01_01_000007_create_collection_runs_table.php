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
CREATE TABLE `collection_runs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `source_definition_id` BIGINT UNSIGNED NOT NULL,
  `period_from` DATE NOT NULL,
  `period_to` DATE NOT NULL,
  `started_at` DATETIME(6) NOT NULL,
  `finished_at` DATETIME(6) NULL,
  `status` ENUM('queued','running','succeeded','partial','failed','cancelled') NOT NULL,
  `counts_json` JSON NULL,
  `error_message` TEXT NULL,
  `created_at` DATETIME(6) NOT NULL,
  `updated_at` DATETIME(6) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `ix_collection_runs_1` (`source_definition_id`, `started_at`),
  KEY `ix_collection_runs_2` (`status`, `started_at`),
  CONSTRAINT `fk_collection_runs_1` FOREIGN KEY (`source_definition_id`) REFERENCES `source_definitions` (`id`),
  CONSTRAINT `ck_collection_runs_period` CHECK (period_from <= period_to),
  CONSTRAINT `ck_collection_runs_finish` CHECK (finished_at IS NULL OR started_at <= finished_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    }

    public function down(): void
    {
        DB::connection($this->getConnection())->statement('DROP TABLE `collection_runs`');
    }
};
