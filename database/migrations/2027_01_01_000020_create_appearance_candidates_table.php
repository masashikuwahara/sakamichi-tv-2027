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
CREATE TABLE `appearance_candidates` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `candidate_key` CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `source_record_id` BIGINT UNSIGNED NULL,
  `member_id` BIGINT UNSIGNED NULL,
  `episode_id` BIGINT UNSIGNED NULL,
  `appearance_id` BIGINT UNSIGNED NULL,
  `raw_member_text` TEXT NULL,
  `raw_program_text` TEXT NULL,
  `raw_schedule_text` TEXT NULL,
  `review_status` ENUM('new','awaiting_evidence','accepted_confirmed','accepted_provisional','rejected','duplicate') NOT NULL DEFAULT 'new',
  `content_basis` ENUM('studio','location','new_vtr','new_comment','drama_scene','voice','independent_music_segment','archival_only','still_photo','name_only','unknown') NOT NULL DEFAULT 'unknown',
  `reason` TEXT NULL,
  `reason_code` VARCHAR(64) NULL,
  `review_revision` INT UNSIGNED NOT NULL DEFAULT 1,
  `requires_recheck_at` DATETIME(6) NULL,
  `recheck_reason` TEXT NULL,
  `created_at` DATETIME(6) NOT NULL,
  `updated_at` DATETIME(6) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_appearance_candidates_1` (`candidate_key`),
  KEY `ix_appearance_candidates_1` (`review_status`, `created_at`),
  KEY `ix_appearance_candidates_2` (`member_id`, `episode_id`),
  KEY `ix_appearance_candidates_3` (`requires_recheck_at`),
  CONSTRAINT `fk_appearance_candidates_1` FOREIGN KEY (`source_record_id`) REFERENCES `source_records` (`id`),
  CONSTRAINT `fk_appearance_candidates_2` FOREIGN KEY (`member_id`) REFERENCES `members` (`id`),
  CONSTRAINT `fk_appearance_candidates_3` FOREIGN KEY (`episode_id`) REFERENCES `episodes` (`id`),
  CONSTRAINT `fk_appearance_candidates_4` FOREIGN KEY (`appearance_id`) REFERENCES `appearances` (`id`),
  CONSTRAINT `ck_appearance_candidates_accepted` CHECK (review_status NOT IN ('accepted_confirmed','accepted_provisional') OR (appearance_id IS NOT NULL AND member_id IS NOT NULL AND episode_id IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    }

    public function down(): void
    {
        DB::connection($this->getConnection())->statement('DROP TABLE `appearance_candidates`');
    }
};
