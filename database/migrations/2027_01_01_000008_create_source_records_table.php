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
CREATE TABLE `source_records` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `source_definition_id` BIGINT UNSIGNED NOT NULL,
  `item_key` CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `canonical_url` VARCHAR(2048) NULL,
  `first_seen_at` DATETIME(6) NOT NULL,
  `last_seen_at` DATETIME(6) NOT NULL,
  `missing_since_at` DATETIME(6) NULL,
  `created_at` DATETIME(6) NOT NULL,
  `updated_at` DATETIME(6) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_source_records_1` (`source_definition_id`, `item_key`),
  CONSTRAINT `fk_source_records_1` FOREIGN KEY (`source_definition_id`) REFERENCES `source_definitions` (`id`),
  CONSTRAINT `ck_source_records_seen` CHECK (first_seen_at <= last_seen_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    }

    public function down(): void
    {
        DB::connection($this->getConnection())->statement('DROP TABLE `source_records`');
    }
};
