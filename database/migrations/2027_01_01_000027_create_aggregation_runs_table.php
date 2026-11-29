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
CREATE TABLE `aggregation_runs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `rule_version_id` BIGINT UNSIGNED NOT NULL,
  `period_from` DATETIME(6) NOT NULL,
  `period_to` DATETIME(6) NOT NULL,
  `filters_json` JSON NOT NULL,
  `dataset_fingerprint` CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
  `input_manifest_json` JSON NULL,
  `generated_at` DATETIME(6) NULL,
  `status` ENUM('queued','running','succeeded','failed') NOT NULL,
  `summary_json` JSON NULL,
  `error_message` TEXT NULL,
  `created_at` DATETIME(6) NOT NULL,
  `updated_at` DATETIME(6) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `ix_aggregation_runs_1` (`status`, `generated_at`),
  KEY `ix_aggregation_runs_2` (`period_from`, `period_to`),
  CONSTRAINT `fk_aggregation_runs_1` FOREIGN KEY (`rule_version_id`) REFERENCES `rule_versions` (`id`),
  CONSTRAINT `ck_aggregation_runs_period` CHECK (period_from < period_to),
  CONSTRAINT `ck_aggregation_runs_success` CHECK (status <> 'succeeded' OR (dataset_fingerprint IS NOT NULL AND input_manifest_json IS NOT NULL AND generated_at IS NOT NULL AND summary_json IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    }

    public function down(): void
    {
        DB::connection($this->getConnection())->statement('DROP TABLE `aggregation_runs`');
    }
};
