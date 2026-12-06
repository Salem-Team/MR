<?php

namespace Database\Seeders;

use App\Models\ResourceArticle;
use App\Models\SiteService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Seed a small set of industry-neutral resource articles for fresh installs.
 * Tenant-specific content should be managed via CMS after ROOTK deploy.
 */
class ResourceArticlesSeeder extends Seeder
{
    public function run(): void
    {
        if (ResourceArticle::query()->exists()) {
            return;
        }

        $rows = $this->definitions();
        $n = count($rows);

        foreach ($rows as $i => $def) {
            $serviceId = SiteService::query()->where('slug', $def['service_slug'])->value('id');

            ResourceArticle::create([
                'title' => $def['title'],
                'slug' => $def['slug'],
                'content' => $this->buildHtml($def),
                'meta_title' => $def['meta_title'] ?? ($def['title'].' | '.branding()->displayName()),
                'meta_description' => Str::limit($def['excerpt'], 158, ''),
                'keywords' => $def['keywords'] ?? null,
                'status' => 'published',
                'published_at' => now()->subDays($n - $i),
                'primary_site_service_id' => $serviceId,
                'faq_json' => $def['faq'],
            ]);
        }
    }

    /**
     * @return list<array{slug:string,title:string,service_slug:string,excerpt:string,meta_title?:string,keywords?:string,html:string,faq:array<int, array{question:string,answer:string}>}>
     */
    private function definitions(): array
    {
        $cta = '<p><strong>هل تحتاج تنفيذاً عملياً؟</strong> <a href="/#contact">تواصل معنا</a> أو تصفح <a href="/resources">جميع المقالات</a> و<a href="/services">خدماتنا</a>.</p>';

        $faq = fn () => [
            ['question' => 'هل ينطبق ذلك على شركتي الصغيرة؟', 'answer' => 'معظم المبادئ تنطبق على الشركات الصغيرة والمتوسطة؛ راجع التفاصيل مع فريقك أو معنا.'],
            ['question' => 'متى أتصل بفريق الخدمات؟', 'answer' => 'عند توسع العمليات، أو قبل مشروع كبير، أو عندما تحتاج خطة واضحة للتنفيذ.'],
            ['question' => 'كيف تساعد خدماتكم؟', 'answer' => 'نوفر استشارات وتنفيذ ومتابعة — راجع صفحة الخدمة المرتبطة أو نموذج التواصل.'],
        ];

        return [
            ['slug' => 'operations-playbook-sme', 'title' => 'دليل عملي لتنظيم عمليات الشركات الصغيرة', 'service_slug' => 'operations', 'excerpt' => 'عادات يومية تجعل العمل أكثر وضوحاً وقابلية للقياس.', 'keywords' => 'عمليات، تنظيم عمل', 'html' => '<p>مع <a href="/services/operations">إدارة العمليات</a> يصبح المتابعة أسهل.</p><h2>الأولويات</h2><p>حدد ما يجب قياسه أسبوعياً.</p><h2>التوثيق</h2><p>احفظ القرارات والإجراءات في مكان واحد.</p>'.$cta, 'faq' => $faq()],
            ['slug' => 'consulting-kickoff-checklist', 'title' => 'قائمة تحقق قبل بدء مشروع استشاري', 'service_slug' => 'consulting', 'excerpt' => 'أسئلة تساعد على تحديد النطاق والنتائج المتوقعة.', 'keywords' => 'استشارات، نطاق عمل', 'html' => '<p>ابدأ مع <a href="/services/consulting">الاستشارات</a> بتوضيح الهدف.</p><h2>النتائج</h2><p>عرّف النجاح قبل التنفيذ.</p><h2>الأطراف</h2><p>من يقرر ومن ينفّذ.</p>'.$cta, 'faq' => $faq()],
            ['slug' => 'reporting-dashboard-basics', 'title' => 'أساسيات لوحة التقارير للمدير', 'service_slug' => 'reporting', 'excerpt' => 'ثلاثة مؤشرات تكفي للبداية دون تعقيد.', 'keywords' => 'تقارير، مؤشرات', 'html' => '<p>خدمة <a href="/services/reporting">التقارير والتحليل</a> تساعد على متابعة الأداء.</p><h2>مؤشرات</h2><p>اختر ما يؤثر على القرار.</p><h2>دورية</h2><p>أسبوعية أو شهرية بثبات.</p>'.$cta, 'faq' => $faq()],
            ['slug' => 'customer-support-response-sla', 'title' => 'كيف تبني زمن استجابة واضح لدعم العملاء', 'service_slug' => 'customer-support', 'excerpt' => 'إطار بسيط لتجربة دعم متسقة.', 'keywords' => 'دعم عملاء، SLA', 'html' => '<p>مع <a href="/services/customer-support">دعم العملاء</a> يصبح التواصل منظماً.</p><h2>القنوات</h2><p>حدد أين يستقبل الفريق الطلبات.</p><h2>المتابعة</h2><p>أغلق كل طلب بتوثيق واضح.</p>'.$cta, 'faq' => $faq()],
            ['slug' => 'choosing-service-partner', 'title' => 'كيف تختار شريك خدمات مهنية؟', 'service_slug' => 'consulting', 'excerpt' => 'معايير عملية قبل التعاقد.', 'keywords' => 'شراكة، خدمات مهنية', 'html' => '<p>ابحث عن وضوح في النطاق والأتعاب والتواصل — ثم راجع <a href="/services">خدماتنا</a>.</p><h2>الشفافية</h2><p>اتفاق مكتوب للنطاق والمتابعة.</p>'.$cta, 'faq' => $faq()],
            ['slug' => 'team-handoff-practices', 'title' => 'أفضل ممارسات تسليم العمل بين الفرق', 'service_slug' => 'operations', 'excerpt' => 'تقليل الفاقد عند انتقال المهام.', 'keywords' => 'تسليم، فرق', 'html' => '<p>يرتبط بـ <a href="/services/operations">إدارة العمليات</a>.</p><h2>قائمة تحقق</h2><p>ما الذي يجب أن يعرفه المستلم.</p>'.$cta, 'faq' => $faq()],
        ];
    }

    /**
     * @param  array{html: string, faq?: mixed}  $def
     */
    private function buildHtml(array $def): string
    {
        return $def['html'];
    }
}
