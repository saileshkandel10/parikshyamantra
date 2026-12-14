<?php
namespace Database\Seeders;
use App\Models\CommissionRule;
use Illuminate\Database\Seeder;
/** Platform default commission: 30% platform / 70% teacher pool. Admin-configurable. */
class CommissionRuleSeeder extends Seeder {
    public function run(): void {
        CommissionRule::firstOrCreate(
            ['scope'=>'platform','course_id'=>null,'teacher_user_id'=>null],
            ['platform_share_percent'=>30,'assistant_share_percent'=>null,'is_active'=>true,
             'notes'=>'Platform default commission (Phase 7). Changeable in Admin → Commission rules.']
        );
    }
}
