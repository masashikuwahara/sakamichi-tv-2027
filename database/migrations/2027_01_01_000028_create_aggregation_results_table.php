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
CREATE TABLE `aggregation_results` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `aggregation_run_id` BIGINT UNSIGNED NOT NULL,
  `result_key` VARCHAR(191) NOT NULL,
  `scope` ENUM('member_total','member_by_group','group_total','group_music') NOT NULL,
  `member_id` BIGINT UNSIGNED NULL,
  `group_id` BIGINT UNSIGNED NULL,
  `display_name` VARCHAR(255) NOT NULL,
  `group_label` VARCHAR(100) NULL,
  `rank` INT UNSIGNED NULL,
  `total` INT UNSIGNED NOT NULL DEFAULT 0,
  `regular` INT UNSIGNED NOT NULL DEFAULT 0,
  `guest` INT UNSIGNED NOT NULL DEFAULT 0,
  `pending_type` INT UNSIGNED NOT NULL DEFAULT 0,
  `confirmed` INT UNSIGNED NOT NULL DEFAULT 0,
  `provisional` INT UNSIGNED NOT NULL DEFAULT 0,
  `drama` INT UNSIGNED NOT NULL DEFAULT 0,
  `distinct_programs` INT UNSIGNED NOT NULL DEFAULT 0,
  `distinct_episodes` INT UNSIGNED NOT NULL DEFAULT 0,
  `extra_json` JSON NULL,
  `created_at` DATETIME(6) NOT NULL,
  `updated_at` DATETIME(6) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_aggregation_results_1` (`aggregation_run_id`, `result_key`),
  KEY `ix_aggregation_results_1` (`aggregation_run_id`, `scope`, `rank`),
  CONSTRAINT `fk_aggregation_results_1` FOREIGN KEY (`aggregation_run_id`) REFERENCES `aggregation_runs` (`id`),
  CONSTRAINT `fk_aggregation_results_2` FOREIGN KEY (`member_id`) REFERENCES `members` (`id`),
  CONSTRAINT `fk_aggregation_results_3` FOREIGN KEY (`group_id`) REFERENCES `groups` (`id`),
  CONSTRAINT `ck_aggregation_results_scope` CHECK ((scope = 'member_total' AND member_id IS NOT NULL AND group_id IS NULL) OR (scope = 'member_by_group' AND member_id IS NOT NULL AND group_id IS NOT NULL) OR (scope IN ('group_total','group_music') AND member_id IS NULL AND group_id IS NOT NULL)),
  CONSTRAINT `ck_aggregation_results_quality` CHECK (total = confirmed + provisional),
  CONSTRAINT `ck_aggregation_results_types` CHECK ((scope = 'group_music' AND regular = 0 AND guest = 0 AND pending_type = 0 AND drama = 0) OR (scope <> 'group_music' AND total = regular + guest + pending_type AND drama <= total)),
  CONSTRAINT `ck_aggregation_results_rank` CHECK (`rank` IS NULL OR `rank` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    }

    public function down(): void
    {
        DB::connection($this->getConnection())->statement('DROP TABLE `aggregation_results`');
    }
};
