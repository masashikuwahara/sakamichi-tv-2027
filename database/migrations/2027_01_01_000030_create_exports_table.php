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
CREATE TABLE `exports` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `aggregation_run_id` BIGINT UNSIGNED NOT NULL,
  `file_type` ENUM('csv','xlsx') NOT NULL,
  `file_path` VARCHAR(1024) NOT NULL,
  `checksum` CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `created_at` DATETIME(6) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `ix_exports_1` (`aggregation_run_id`, `created_at`),
  CONSTRAINT `fk_exports_1` FOREIGN KEY (`aggregation_run_id`) REFERENCES `aggregation_runs` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    }

    public function down(): void
    {
        DB::connection($this->getConnection())->statement('DROP TABLE `exports`');
    }
};
