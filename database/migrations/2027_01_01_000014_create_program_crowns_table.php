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
CREATE TABLE `program_crowns` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `program_id` BIGINT UNSIGNED NOT NULL,
  `group_id` BIGINT UNSIGNED NULL,
  `member_id` BIGINT UNSIGNED NULL,
  `starts_at` DATETIME(6) NOT NULL,
  `ends_at` DATETIME(6) NULL,
  `verification_status` ENUM('verified','pending') NOT NULL DEFAULT 'pending',
  `evidence_item_id` BIGINT UNSIGNED NULL,
  `lock_version` INT UNSIGNED NOT NULL DEFAULT 1,
  `created_at` DATETIME(6) NOT NULL,
  `updated_at` DATETIME(6) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `ix_program_crowns_1` (`program_id`, `starts_at`, `ends_at`),
  CONSTRAINT `fk_program_crowns_1` FOREIGN KEY (`program_id`) REFERENCES `programs` (`id`),
  CONSTRAINT `fk_program_crowns_2` FOREIGN KEY (`group_id`) REFERENCES `groups` (`id`),
  CONSTRAINT `fk_program_crowns_3` FOREIGN KEY (`member_id`) REFERENCES `members` (`id`),
  CONSTRAINT `fk_program_crowns_4` FOREIGN KEY (`evidence_item_id`) REFERENCES `evidence_items` (`id`),
  CONSTRAINT `ck_program_crowns_owner` CHECK ((group_id IS NULL AND member_id IS NOT NULL) OR (group_id IS NOT NULL AND member_id IS NULL)),
  CONSTRAINT `ck_program_crowns_period` CHECK (ends_at IS NULL OR starts_at < ends_at),
  CONSTRAINT `ck_program_crowns_evidence` CHECK (verification_status <> 'verified' OR evidence_item_id IS NOT NULL)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    }

    public function down(): void
    {
        DB::connection($this->getConnection())->statement('DROP TABLE `program_crowns`');
    }
};
