<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Audit trail: who changed what, when, with the old and new values. */
class Audit
{
    private const HIDDEN = ['password', 'remember_token', 'code_hash', 'aba_api_key', 'wing_api_key', 'telegram_bot_token', 'sms_api_key', 'updated_at', 'created_at'];

    public static function log(?User $user, string $action, string $entity, $entityId = null, $old = null, $new = null, ?string $description = null): void
    {
        [$old, $new] = self::diff($old, $new);
        DB::table('audit_logs')->insert([
            'user_id' => $user?->id, 'action' => $action, 'entity' => $entity, 'entity_id' => $entityId,
            'old_values' => $old ? json_encode($old, JSON_UNESCAPED_UNICODE) : null,
            'new_values' => $new ? json_encode($new, JSON_UNESCAPED_UNICODE) : null,
            'description' => $description ? mb_strimwidth($description, 0, 250, '…') : null,
            'ip' => request()?->ip(), 'user_agent' => mb_strimwidth((string) request()?->userAgent(), 0, 250), 'created_at' => now(),
        ]);
    }

    /** keep only fields that changed (for updates), drop secrets and timestamps */
    private static function diff($old, $new): array
    {
        $old = $old === null ? null : self::clean((array) $old);
        $new = $new === null ? null : self::clean((array) $new);
        if ($old !== null && $new !== null) {
            $changed = array_keys(array_filter($new, fn ($v, $k) => ! array_key_exists($k, $old) || (string) $old[$k] !== (string) $v, ARRAY_FILTER_USE_BOTH));
            $old = array_intersect_key($old, array_flip($changed));
            $new = array_intersect_key($new, array_flip($changed));
        }

        return [$old ?: null, $new ?: null];
    }

    private static function clean(array $row): array
    {
        foreach ($row as $k => $v) {
            if (in_array($k, self::HIDDEN, true)) {
                unset($row[$k]);
            } elseif (is_array($v) || is_object($v)) {
                $row[$k] = json_encode($v, JSON_UNESCAPED_UNICODE);
            }
        }

        return $row;
    }
}
