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
CREATE TABLE `channels` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(64) NOT NULL,
  `name` VARCHAR(150) NOT NULL,
  `broadcast_type` ENUM('terrestrial','bs','cs') NOT NULL,
  `region` VARCHAR(100) NULL,
  `network_key` VARCHAR(64) NULL,
  `created_at` DATETIME(6) NOT NULL,
  `updated_at` DATETIME(6) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_channels_1` (`code`),
  KEY `ix_channels_1` (`broadcast_type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    }

    public function down(): void
    {
        DB::connection($this->getConnection())->statement('DROP TABLE `channels`');
    }
};
