<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Enums\BroadcastType;
use App\Models\Channel;
use App\Models\ReviewAction;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/** Local channel master mutations. Identity and audit history are retained. */
final class ChannelService
{
    public function createChannel(array $input): Channel
    {
        $data = $this->data($input, true);

        return DB::transaction(function () use ($data): Channel {
            if (Channel::query()->where('code', $data['code'])->exists()) {
                $this->duplicate();
            }
            $channel = new Channel($data['values'] + ['code' => $data['code']]);
            try {
                $this->save($channel);
            } catch (UniqueConstraintViolationException) {
                // The physical unique constraint is the final guard against concurrent inserts.
                $this->duplicate();
            }
            $this->audit($channel, 'create', null, $data['reason']);

            return $channel;
        });
    }

    public function updateChannel(int $id, array $input): Channel
    {
        $data = $this->data($input, false);

        return DB::transaction(function () use ($id, $data): Channel {
            $channel = Channel::query()->lockForUpdate()->findOrFail($id);
            $old = $this->version($channel);
            if (!hash_equals($old, $data['expected_updated_at'])) {
                throw new ConflictHttpException('別の操作で更新されています。再読込して編集してください。');
            }
            if ($channel->broadcast_type->value !== $data['values']['broadcast_type']) {
                // Lock the parent first. InnoDB FK checks serialize concurrent referencing inserts.
                // Use a locking read rather than a potentially older transaction snapshot.
                if ($channel->broadcasts()->lockForUpdate()->first(['broadcasts.id']) !== null) {
                    throw ValidationException::withMessages([
                        'broadcast_type' => '放送実績から参照されている放送局の放送区分は変更できません。',
                    ]);
                }
            }
            $before = $channel->getAttributes();
            $channel->fill($data['values']);
            if (!$channel->isDirty()) {
                return $channel;
            }
            $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
            $prior = new DateTimeImmutable($old, new DateTimeZone('UTC'));
            if ($now <= $prior) {
                $now = $prior->modify('+1 microsecond');
            }
            $channel->updated_at = $now;
            $this->save($channel);
            $this->audit($channel, 'update', $before, $data['reason']);

            return $channel;
        });
    }

    /** The original UTC timestamp is an opaque version token; do not convert to JST. */
    public function version(Channel $channel): string
    {
        return (string) $channel->getRawOriginal('updated_at');
    }

    private function save(Channel $channel): void
    {
        if (!$channel->saveOrFail()) {
            throw new RuntimeException('放送局の保存が中止されました。');
        }
    }

    private function audit(Channel $channel, string $action, ?array $before, string $reason): void
    {
        $channel->refresh();
        $audit = new ReviewAction([
            'target_type' => 'channels',
            'target_id' => $channel->getKey(),
            'action' => $action,
            'old_values' => $before,
            'new_values' => $channel->getAttributes(),
            'reason' => $reason,
            'actor' => 'local_admin',
        ]);
        if (!$audit->saveOrFail()) {
            throw new RuntimeException('放送局の監査ログの保存が中止されました。');
        }
    }

    private function duplicate(): never
    {
        throw ValidationException::withMessages(['code' => 'この放送局コードは登録済みです。']);
    }

    private function data(array $input, bool $create): array
    {
        // Only allow known inputs; never accept IDs, timestamps, actor or audit attributes.
        $allowed = ['code', 'name', 'broadcast_type', 'region', 'network_key', 'reason', 'expected_updated_at'];
        foreach (array_keys($input) as $key) {
            if (!in_array($key, $allowed, true)) {
                throw ValidationException::withMessages([(string) $key => '指定できない項目です。']);
            }
        }
        $data = Validator::make($input, [
            'code' => $create ? ['required', 'string', 'max:64', 'regex:/\A[a-z0-9][a-z0-9_-]*\z/'] : ['missing'],
            'name' => ['required', 'string', 'max:150'],
            'broadcast_type' => ['required', 'string', Rule::in(array_column(BroadcastType::cases(), 'value'))],
            'region' => ['present', 'nullable', 'string', 'max:100'],
            'network_key' => ['present', 'nullable', 'string', 'max:64'],
            'reason' => ['required', 'string', 'max:2000'],
            'expected_updated_at' => $create ? ['missing'] : ['required', 'string', 'regex:/\A[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}\.[0-9]{6}\z/'],
        ])->validate();
        $data['values'] = [
            'name' => $this->clean($data['name'], 'name', false),
            'broadcast_type' => $data['broadcast_type'],
            'region' => $this->clean($data['region'], 'region', true),
            'network_key' => $this->networkKey($data['network_key']),
        ];
        $data['reason'] = $this->clean($data['reason'], 'reason', false);

        return $data;
    }

    private function networkKey(?string $value): ?string
    {
        $value = $this->clean($value, 'network_key', true);
        if ($value !== null && !preg_match('/\A[A-Za-z0-9][A-Za-z0-9_-]*\z/', $value)) {
            throw ValidationException::withMessages(['network_key' => '系列識別キーは半角英数字・ハイフン・アンダースコアで指定してください。']);
        }
        return $value;
    }

    private function clean(?string $value, string $field, bool $nullable): ?string
    {
        if ($value === null && $nullable) {
            return null;
        }
        // Trim Unicode whitespace, including Japanese ideographic spaces.
        $value = preg_replace('/\A[\s\p{Z}]+|[\s\p{Z}]+\z/u', '', $value ?? '');
        if ($value === null || preg_match('/[\p{Cc}\p{Cf}]/u', $value) !== 0) {
            throw ValidationException::withMessages([$field => '有効な文字列を入力してください。']);
        }
        if ($value === '') {
            if ($nullable) {
                return null;
            }
            throw ValidationException::withMessages([$field => '入力は必須です。']);
        }

        return $value;
    }
}
