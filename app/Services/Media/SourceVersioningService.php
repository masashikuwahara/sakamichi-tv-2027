<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Models\SourceDefinition;
use Illuminate\Support\Facades\DB;

final class SourceVersioningService
{
    use WritesSourceVersions;

    public function __construct(private readonly int $runId) {}

    public static function digest(array $payload): string
    {
        return hash('sha256',json_encode($payload,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));
    }

    public function store(int $source_id,string $stable_item_key,string $hash,array $parsed_payload,?string $raw_path=null): array
    {
        OfflineCollectionService::guard();
        if (!preg_match('/\A[a-f0-9]{64}\z/',$stable_item_key) || !hash_equals(self::digest($parsed_payload),$hash)
            || $raw_path!==null || !OfflineCollectionService::fixtureUrl($parsed_payload['url']??null)) {
            throw new \InvalidArgumentException('Invalid fixture identity, content or path.');
        }
        return DB::transaction(function () use ($source_id,$stable_item_key,$hash,$parsed_payload) {
            $source=SourceDefinition::lockForUpdate()->findOrFail($source_id);
            OfflineCollectionService::assertSource($source);
            return $this->writeVersion($this->runId,$source_id,$stable_item_key,$hash,$parsed_payload);
        });
    }
}
