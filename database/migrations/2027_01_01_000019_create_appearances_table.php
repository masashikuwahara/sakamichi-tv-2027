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
CREATE TABLE `appearances` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `episode_id` BIGINT UNSIGNED NOT NULL,
  `member_id` BIGINT UNSIGNED NOT NULL,
  `member_membership_id` BIGINT UNSIGNED NOT NULL,
  `appearance_type` ENUM('regular','guest','pending_type') NOT NULL,
  `verification_status` ENUM('confirmed','provisional') NOT NULL,
  `lifecycle_status` ENUM('active','revoked') NOT NULL DEFAULT 'active',
  `content_basis` ENUM('studio','location','new_vtr','new_comment','drama_scene','voice','independent_music_segment','archival_only','still_photo','name_only','unknown') NOT NULL,
  `approved_at` DATETIME(6) NOT NULL,
  `lock_version` INT UNSIGNED NOT NULL DEFAULT 1,
  `notes` TEXT NULL,
  `created_at` DATETIME(6) NOT NULL,
  `updated_at` DATETIME(6) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_appearances_1` (`episode_id`, `member_id`),
  KEY `ix_appearances_1` (`member_id`, `episode_id`),
  KEY `ix_appearances_2` (`lifecycle_status`, `verification_status`),
  CONSTRAINT `fk_appearances_1` FOREIGN KEY (`episode_id`) REFERENCES `episodes` (`id`),
  CONSTRAINT `fk_appearances_2` FOREIGN KEY (`member_id`) REFERENCES `members` (`id`),
  CONSTRAINT `fk_appearances_3` FOREIGN KEY (`member_membership_id`, `member_id`) REFERENCES `member_memberships` (`id`, `member_id`),
  CONSTRAINT `ck_appearances_basis` CHECK (lifecycle_status <> 'active' OR content_basis NOT IN ('archival_only','still_photo','name_only','unknown'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    }

    public function down(): void
    {
        DB::connection($this->getConnection())->statement('DROP TABLE `appearances`');
    }
};
