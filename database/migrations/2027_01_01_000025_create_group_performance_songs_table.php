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
CREATE TABLE `group_performance_songs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `group_performance_id` BIGINT UNSIGNED NOT NULL,
  `song_title` VARCHAR(255) NOT NULL,
  `normalized_song_title` VARCHAR(255) NOT NULL,
  `performance_order` SMALLINT UNSIGNED NOT NULL,
  `created_at` DATETIME(6) NOT NULL,
  `updated_at` DATETIME(6) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_group_performance_songs_1` (`group_performance_id`, `performance_order`),
  CONSTRAINT `fk_group_performance_songs_1` FOREIGN KEY (`group_performance_id`) REFERENCES `group_performances` (`id`),
  CONSTRAINT `ck_group_performance_songs_order` CHECK (performance_order > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    }

    public function down(): void
    {
        DB::connection($this->getConnection())->statement('DROP TABLE `group_performance_songs`');
    }
};
