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
CREATE TABLE `coverage_days` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `source_definition_id` BIGINT UNSIGNED NOT NULL,
  `target_date_jst` DATE NOT NULL,
  `coverage_status` ENUM('not_checked','complete','complete_no_items','partial','failed','unavailable') NOT NULL,
  `checked_at` DATETIME(6) NULL,
  `collection_run_id` BIGINT UNSIGNED NULL,
  `notes` TEXT NULL,
  `created_at` DATETIME(6) NOT NULL,
  `updated_at` DATETIME(6) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_coverage_days_1` (`source_definition_id`, `target_date_jst`),
  KEY `ix_coverage_days_1` (`target_date_jst`, `coverage_status`),
  CONSTRAINT `fk_coverage_days_1` FOREIGN KEY (`source_definition_id`) REFERENCES `source_definitions` (`id`),
  CONSTRAINT `fk_coverage_days_2` FOREIGN KEY (`collection_run_id`) REFERENCES `collection_runs` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    }

    public function down(): void
    {
        DB::connection($this->getConnection())->statement('DROP TABLE `coverage_days`');
    }
};
