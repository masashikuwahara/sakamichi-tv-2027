<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Models\{CollectionRun,SourceDefinition,SourceRecord,SourceRecordVersion};
use Illuminate\Support\Facades\DB;

final class SourceVersioningService
{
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
            $run=CollectionRun::where('source_definition_id',$source_id)->where('status','running')->lockForUpdate()->findOrFail($this->runId);
            $record=SourceRecord::where('source_definition_id',$source_id)->where('item_key',$stable_item_key)->lockForUpdate()->first();
            $returned=$record?->missing_since_at!==null;
            $record??=new SourceRecord(['source_definition_id'=>$source_id,'item_key'=>$stable_item_key,'first_seen_at'=>$run->started_at]);
            if ($record->last_seen_at && $record->last_seen_at>$run->started_at) {
                throw new \LogicException('Out-of-order observation.');
            }
            $record->fill(['canonical_url'=>$parsed_payload['url'],'last_seen_at'=>$run->started_at,'missing_since_at'=>null]);
            if (!$record->saveOrFail()) { throw new \RuntimeException('Record save failed.'); }
            $version=$record->versions()->orderByDesc('version_no')->lockForUpdate()->first();
            $changed=$version?->content_hash!==$hash;
            if ($changed) {
                $version=new SourceRecordVersion(['source_record_id'=>$record->id,'version_no'=>($version?->version_no??0)+1,
                    'content_hash'=>$hash,'normalized_payload'=>$parsed_payload,'first_seen_at'=>$run->started_at,'collection_run_id'=>$run->id]);
                if (!$version->saveOrFail()) { throw new \RuntimeException('Version save failed.'); }
            }
            return ['record_id'=>$record->id,'version_id'=>$version->id,'changed'=>$changed,'returned'=>$returned];
        });
    }
}
