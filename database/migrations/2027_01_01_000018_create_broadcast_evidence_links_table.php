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
CREATE TABLE `broadcast_evidence_links` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `broadcast_id` BIGINT UNSIGNED NOT NULL,
  `evidence_item_id` BIGINT UNSIGNED NOT NULL,
  `evidence_role` ENUM('primary','supporting','contradicting','first_air','rerun','membership','role','crown') NOT NULL DEFAULT 'supporting',
  `created_at` DATETIME(6) NOT NULL,
  `updated_at` DATETIME(6) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_broadcast_evidence_links_1` (`broadcast_id`, `evidence_item_id`),
  CONSTRAINT `fk_broadcast_evidence_links_1` FOREIGN KEY (`broadcast_id`) REFERENCES `broadcasts` (`id`),
  CONSTRAINT `fk_broadcast_evidence_links_2` FOREIGN KEY (`evidence_item_id`) REFERENCES `evidence_items` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    }

    public function down(): void
    {
        DB::connection($this->getConnection())->statement('DROP TABLE `broadcast_evidence_links`');
    }
};
