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
CREATE TABLE `group_performances` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `episode_id` BIGINT UNSIGNED NOT NULL,
  `group_id` BIGINT UNSIGNED NOT NULL,
  `verification_status` ENUM('confirmed','provisional') NOT NULL,
  `lifecycle_status` ENUM('active','revoked') NOT NULL DEFAULT 'active',
  `evidence_item_id` BIGINT UNSIGNED NOT NULL,
  `lock_version` INT UNSIGNED NOT NULL DEFAULT 1,
  `notes` TEXT NULL,
  `created_at` DATETIME(6) NOT NULL,
  `updated_at` DATETIME(6) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_group_performances_1` (`episode_id`, `group_id`),
  KEY `ix_group_performances_1` (`group_id`, `episode_id`),
  CONSTRAINT `fk_group_performances_1` FOREIGN KEY (`episode_id`) REFERENCES `episodes` (`id`),
  CONSTRAINT `fk_group_performances_2` FOREIGN KEY (`group_id`) REFERENCES `groups` (`id`),
  CONSTRAINT `fk_group_performances_3` FOREIGN KEY (`evidence_item_id`) REFERENCES `evidence_items` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    }

    public function down(): void
    {
        DB::connection($this->getConnection())->statement('DROP TABLE `group_performances`');
    }
};
