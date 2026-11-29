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
CREATE TABLE `episodes` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `program_id` BIGINT UNSIGNED NOT NULL,
  `logical_episode_key` CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `episode_no` VARCHAR(64) NULL,
  `title` VARCHAR(255) NULL,
  `content_variant` ENUM('standard','new_revision','special','unknown') NOT NULL DEFAULT 'unknown',
  `first_tv_aired_at` DATETIME(6) NULL,
  `first_tv_verification` ENUM('confirmed','provisional','unknown') NOT NULL DEFAULT 'unknown',
  `first_tv_evidence_item_id` BIGINT UNSIGNED NULL,
  `genre_override` ENUM('variety','news_info','quiz','talk','drama','music','documentary','sports','other','unknown') NULL,
  `crown_override` ENUM('inherit','exclude','include') NOT NULL DEFAULT 'inherit',
  `crown_override_evidence_item_id` BIGINT UNSIGNED NULL,
  `merged_into_episode_id` BIGINT UNSIGNED NULL,
  `lock_version` INT UNSIGNED NOT NULL DEFAULT 1,
  `notes` TEXT NULL,
  `created_at` DATETIME(6) NOT NULL,
  `updated_at` DATETIME(6) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_episodes_1` (`program_id`, `logical_episode_key`),
  KEY `ix_episodes_1` (`first_tv_aired_at`),
  CONSTRAINT `fk_episodes_1` FOREIGN KEY (`program_id`) REFERENCES `programs` (`id`),
  CONSTRAINT `fk_episodes_2` FOREIGN KEY (`first_tv_evidence_item_id`) REFERENCES `evidence_items` (`id`),
  CONSTRAINT `fk_episodes_3` FOREIGN KEY (`crown_override_evidence_item_id`) REFERENCES `evidence_items` (`id`),
  CONSTRAINT `fk_episodes_4` FOREIGN KEY (`merged_into_episode_id`) REFERENCES `episodes` (`id`),
  CONSTRAINT `ck_episodes_first_air` CHECK (first_tv_verification = 'unknown' OR (first_tv_aired_at IS NOT NULL AND first_tv_evidence_item_id IS NOT NULL)),
  CONSTRAINT `ck_episodes_crown` CHECK (crown_override = 'inherit' OR crown_override_evidence_item_id IS NOT NULL)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    }

    public function down(): void
    {
        DB::connection($this->getConnection())->statement('DROP TABLE `episodes`');
    }
};
