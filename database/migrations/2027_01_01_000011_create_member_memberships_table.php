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
CREATE TABLE `member_memberships` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `member_id` BIGINT UNSIGNED NOT NULL,
  `group_id` BIGINT UNSIGNED NOT NULL,
  `generation_id` BIGINT UNSIGNED NULL,
  `started_at` DATETIME(6) NOT NULL,
  `ended_at` DATETIME(6) NULL,
  `verification_status` ENUM('verified','pending') NOT NULL DEFAULT 'pending',
  `evidence_item_id` BIGINT UNSIGNED NULL,
  `lock_version` INT UNSIGNED NOT NULL DEFAULT 1,
  `created_at` DATETIME(6) NOT NULL,
  `updated_at` DATETIME(6) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_member_memberships_1` (`id`, `member_id`),
  KEY `ix_member_memberships_1` (`member_id`, `started_at`, `ended_at`),
  KEY `ix_member_memberships_2` (`group_id`, `started_at`),
  CONSTRAINT `fk_member_memberships_1` FOREIGN KEY (`member_id`) REFERENCES `members` (`id`),
  CONSTRAINT `fk_member_memberships_2` FOREIGN KEY (`group_id`) REFERENCES `groups` (`id`),
  CONSTRAINT `fk_member_memberships_3` FOREIGN KEY (`generation_id`, `group_id`) REFERENCES `generations` (`id`, `group_id`),
  CONSTRAINT `fk_member_memberships_4` FOREIGN KEY (`evidence_item_id`) REFERENCES `evidence_items` (`id`),
  CONSTRAINT `ck_member_memberships_period` CHECK (ended_at IS NULL OR started_at < ended_at),
  CONSTRAINT `ck_member_memberships_evidence` CHECK (verification_status <> 'verified' OR evidence_item_id IS NOT NULL)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    }

    public function down(): void
    {
        DB::connection($this->getConnection())->statement('DROP TABLE `member_memberships`');
    }
};
