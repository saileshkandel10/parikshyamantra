<?php
namespace Database\Seeders;
use App\Models\ArticleCategory;
use App\Models\CmsPage;
use App\Models\NavigationMenu;
use App\Models\NavigationMenuItem;
use App\Models\ResourceCategory;
use Illuminate\Database\Seeder;

/** Phase 10 reference content: neutral CMS pages + DB menus.
 *  No invented address/phone. Idempotent; admin edits are not overwritten. */
class ContentSeeder extends Seeder {
    public function run(): void {
        $pages = [
            ['about','About ParikshyaMantra','हाम्रो बारेमा','<p>ParikshyaMantra is an online examination and learning platform for Nepal, bringing together students, verified teachers and institutions for Loksewa, banking, teaching, health, entrance and professional examinations.</p><p>Learn smart, practise with purpose, and walk into your exam with confidence — in English and Nepali.</p>',1],
            ['contact','Contact','सम्पर्क','<p>For support, please sign in to your account and use the help options in your dashboard, or reach us through our official social channels listed on this website.</p><p>We reply during working hours, Sunday to Friday.</p>',2],
            ['privacy','Privacy Policy','गोपनीयता नीति','<p>We collect only the information needed to run your account, examinations and learning progress. We do not sell your personal data.</p><p>Payment proofs and private study materials are stored privately and are only accessible to you and authorized staff.</p><p>You can manage your notification preferences from your profile at any time.</p>',3],
            ['terms','Terms of Service','सेवा सर्तहरू','<p>By using ParikshyaMantra you agree to use the platform honestly: one account per person, no sharing of paid content, and no attempts to access other users\' data.</p><p>Examination rules shown before each test apply to that attempt. Refunds follow the policy shown at checkout.</p>',4],
            ['faq','Frequently Asked Questions','बारम्बार सोधिने प्रश्नहरू','<h3>How do I start?</h3><p>Create a free student account, choose your examination goal, and explore courses and practice tests.</p><h3>How do I pay?</h3><p>Add items to your cart and pay by bank transfer, eSewa or Khalti, then upload your payment proof for verification.</p><h3>Can teachers join?</h3><p>Yes — apply as a teacher from your account and our team will verify your application.</p>',5],
        ];
        foreach ($pages as [$slug,$en,$ne,$body,$sort]) {
            CmsPage::firstOrCreate(['slug'=>$slug], [
                'title_en'=>$en,'title_ne'=>$ne,'body_en'=>$body,'body_ne'=>null,
                'template'=>'default','show_in_footer'=>true,'sort_order'=>$sort,
                'status'=>'published','publish_at'=>now(),'published_at'=>now(),
                'meta_title_en'=>$en.' — ParikshyaMantra','robots'=>'index,follow',
            ]);
        }
        foreach ([['Exam Preparation','परीक्षा तयारी','exam-preparation'],['Study Tips','अध्ययन टिप्स','study-tips'],
                  ['Career Guidance','करियर मार्गदर्शन','career-guidance'],['Current Affairs','समसामयिक','current-affairs']] as $i=>[$en,$ne,$slug]) {
            ArticleCategory::firstOrCreate(['slug'=>$slug],['name_en'=>$en,'name_ne'=>$ne,'sort_order'=>$i+1,'is_active'=>true]);
        }
        foreach ([['Notes','नोटहरू','notes'],['Past Papers','पुराना प्रश्नपत्र','past-papers'],
                  ['Syllabus','पाठ्यक्रम','syllabus'],['Guides','गाइडहरू','guides']] as $i=>[$en,$ne,$slug]) {
            ResourceCategory::firstOrCreate(['slug'=>$slug],['name_en'=>$en,'name_ne'=>$ne,'sort_order'=>$i+1,'is_active'=>true]);
        }
        $menus = [
            'header'=>['Header',[
                ['Home','गृहपृष्ठ','/','all'],['Examinations','परीक्षाहरू','/examinations','all'],
                ['Courses','कोर्सहरू','/student/courses','auth'],['Packages','प्याकेजहरू','/packages','all'],
                ['Blog','ब्लग','/blog','all'],['Current Affairs','समसामयिक','/current-affairs','all'],
                ['Notices','सूचनाहरू','/notices','all'],['Resources','स्रोतहरू','/resources','all'],
                ['Login','लगइन','/login','guest'],['Register','दर्ता','/register','guest'],
            ]],
            'footer'=>['Footer',[
                ['About','हाम्रो बारेमा','/page/about','all'],['Contact','सम्पर्क','/page/contact','all'],
                ['Privacy','गोपनीयता','/page/privacy','all'],['Terms','सर्तहरू','/page/terms','all'],
                ['FAQ','प्रश्नोत्तर','/page/faq','all'],['Blog','ब्लग','/blog','all'],
                ['Notices','सूचनाहरू','/notices','all'],['Resources','स्रोतहरू','/resources','all'],
            ]],
            'mobile'=>['Mobile',[
                ['Home','गृहपृष्ठ','/','all'],['Examinations','परीक्षाहरू','/examinations','all'],
                ['Packages','प्याकेजहरू','/packages','all'],['Blog','ब्लग','/blog','all'],
                ['Current Affairs','समसामयिक','/current-affairs','all'],['Notices','सूचनाहरू','/notices','all'],
                ['Resources','स्रोतहरू','/resources','all'],
                ['Login','लगइन','/login','guest'],['Register','दर्ता','/register','guest'],
            ]],
        ];
        foreach ($menus as $location=>[$name,$items]) {
            $menu = NavigationMenu::firstOrCreate(['location'=>$location],['name'=>$name]);
            foreach ($items as $i=>[$en,$ne,$url,$vis]) {
                NavigationMenuItem::firstOrCreate(
                    ['navigation_menu_id'=>$menu->id,'label_en'=>$en],
                    ['label_ne'=>$ne,'url'=>$url,'sort_order'=>$i+1,'is_active'=>true,
                     'target'=>'_self','visibility'=>$vis]);
            }
        }
    }
}
