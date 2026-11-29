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
CREATE TABLE `source_record_versions` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `source_record_id` BIGINT UNSIGNED NOT NULL,
  `version_no` INT UNSIGNED NOT NULL,
  `content_hash` CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `normalized_payload` JSON NOT NULL,
  `raw_path` VARCHAR(1024) NULL,
  `first_seen_at` DATETIME(6) NOT NULL,
  `collection_run_id` BIGINT UNSIGNED NOT NULL,
  `created_at` DATETIME(6) NOT NULL,
  `updated_at` DATETIME(6) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_source_record_versions_1` (`source_record_id`, `version_no`),
  CONSTRAINT `fk_source_record_versions_1` FOREIGN KEY (`source_record_id`) REFERENCES `source_records` (`id`),
  CONSTRAINT `fk_source_record_versions_2` FOREIGN KEY (`collection_run_id`) REFERENCES `collection_runs` (`id`),
  CONSTRAINT `ck_source_record_versions_version` CHECK (version_no > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    }

    public function down(): void
    {
        DB::connection($this->getConnection())->statement('DROP TABLE `source_record_versions`');
    }
};
