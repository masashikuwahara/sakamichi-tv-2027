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
CREATE TABLE `programs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `canonical_name` VARCHAR(255) NOT NULL,
  `default_genre` ENUM('variety','news_info','quiz','talk','drama','music','documentary','sports','other','unknown') NOT NULL DEFAULT 'unknown',
  `crown_review_status` ENUM('pending','reviewed') NOT NULL DEFAULT 'pending',
  `crown_review_evidence_id` BIGINT UNSIGNED NULL,
  `notes` TEXT NULL,
  `lock_version` INT UNSIGNED NOT NULL DEFAULT 1,
  `created_at` DATETIME(6) NOT NULL,
  `updated_at` DATETIME(6) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `ix_programs_1` (`canonical_name`),
  KEY `ix_programs_2` (`default_genre`),
  CONSTRAINT `fk_programs_1` FOREIGN KEY (`crown_review_evidence_id`) REFERENCES `evidence_items` (`id`),
  CONSTRAINT `ck_programs_review` CHECK (crown_review_status <> 'reviewed' OR crown_review_evidence_id IS NOT NULL)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    }

    public function down(): void
    {
        DB::connection($this->getConnection())->statement('DROP TABLE `programs`');
    }
};
