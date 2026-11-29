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
CREATE TABLE `broadcasts` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `episode_id` BIGINT UNSIGNED NOT NULL,
  `channel_id` BIGINT UNSIGNED NOT NULL,
  `broadcast_key` CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `scheduled_start_at` DATETIME(6) NULL,
  `actual_start_at` DATETIME(6) NULL,
  `actual_end_at` DATETIME(6) NULL,
  `original_schedule_text` VARCHAR(255) NULL,
  `air_status` ENUM('scheduled','aired','cancelled','postponed','unknown') NOT NULL DEFAULT 'unknown',
  `broadcast_kind` ENUM('original','simulcast','delayed','rerun','revised','unknown') NOT NULL DEFAULT 'unknown',
  `rerun_of_broadcast_id` BIGINT UNSIGNED NULL,
  `lock_version` INT UNSIGNED NOT NULL DEFAULT 1,
  `created_at` DATETIME(6) NOT NULL,
  `updated_at` DATETIME(6) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_broadcasts_1` (`episode_id`, `broadcast_key`),
  KEY `ix_broadcasts_1` (`channel_id`, `actual_start_at`),
  KEY `ix_broadcasts_2` (`episode_id`, `actual_start_at`),
  CONSTRAINT `fk_broadcasts_1` FOREIGN KEY (`episode_id`) REFERENCES `episodes` (`id`),
  CONSTRAINT `fk_broadcasts_2` FOREIGN KEY (`channel_id`) REFERENCES `channels` (`id`),
  CONSTRAINT `fk_broadcasts_3` FOREIGN KEY (`rerun_of_broadcast_id`) REFERENCES `broadcasts` (`id`),
  CONSTRAINT `ck_broadcasts_aired` CHECK (air_status <> 'aired' OR actual_start_at IS NOT NULL),
  CONSTRAINT `ck_broadcasts_end` CHECK (actual_end_at IS NULL OR (actual_start_at IS NOT NULL AND actual_start_at < actual_end_at))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    }

    public function down(): void
    {
        DB::connection($this->getConnection())->statement('DROP TABLE `broadcasts`');
    }
};
