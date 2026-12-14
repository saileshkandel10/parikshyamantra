<?php
namespace App\Domain\Communication;
use App\Models\NotificationPreference;
use App\Models\User;
final class NotificationPreferences {
    public const CATEGORIES = ['exams','results','courses','orders','notices','subscription','system'];
    public static function defaults(): array {
        $out=[]; foreach (self::CATEGORIES as $c) $out[$c]=['in_app'=>true,'email'=>true,'sms'=>false];
        return $out;
    }
    public static function forUser(User $u): array {
        $out = self::defaults();
        foreach (NotificationPreference::where('user_id',$u->id)->get() as $p) {
            if (isset($out[$p->category])) $out[$p->category]=['in_app'=>(bool)$p->in_app,'email'=>(bool)$p->email,'sms'=>(bool)$p->sms];
        }
        return $out;
    }
    public static function allows(User $u, string $category, string $channel): bool {
        if ($category==='system' && in_array($channel,['in_app','email'],true)) return true; // system always
        $prefs = self::forUser($u);
        return $prefs[$category][$channel] ?? ($channel!=='sms');
    }
}
