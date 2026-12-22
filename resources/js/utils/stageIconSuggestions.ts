// كلمات اسم المرحلة (بعد التطبيع) ← الأيقونات المناسبة لها؛ الأولى هي الأنسب، والاسم غير المعروف يأخذ مجموعة عامة
const rules: Array<[string[], string[]]> = [
  [['عقد', 'تعاقد', 'امضا', 'توقيع', 'contract'], ['signature', 'file-text', 'heart-handshake', 'clipboard-check', 'pencil']],
  [['عرض', 'سعر', 'اسعار', 'offer', 'quot'], ['file-invoice', 'file-text', 'receipt', 'cash']],
  [['مقايس', 'حساب', 'تكلف', 'كميات'], ['calculator', 'file-invoice', 'clipboard-check']],
  [['دفع', 'فلوس', 'مقدم', 'قسط', 'تحصيل', 'فاتور', 'ماليه', 'عربون'], ['cash', 'receipt', 'file-invoice']],
  [['معاين', 'زيار', 'موقع', 'visit'], ['helmet', 'map-pin', 'eye', 'camera', 'home']],
  [['رفع', 'مقاس', 'قياس'], ['ruler-measure', 'ruler-2', 'camera']],
  [['2d', 'مخطط', 'كروكي', 'رسم'], ['ruler-2', 'pencil', 'ruler-measure']],
  [['3d', 'مجسم', 'ثلاثي'], ['cube', 'stack-2', 'palette']],
  [['تصميم', 'ديكور', 'الوان', 'design'], ['palette', 'pencil', 'ruler-2', 'cube', 'lamp']],
  [['اجتماع', 'مقابل', 'meeting'], ['users', 'calendar-event', 'message', 'heart-handshake']],
  [['حجز', 'موعد', 'ميعاد', 'جدول'], ['calendar-event', 'clipboard-check']],
  [['مكالم', 'اتصال', 'تليفون', 'متابع'], ['phone', 'brand-whatsapp', 'message', 'mail']],
  [['عميل', 'عملا', 'زبون', 'زباين', 'client', 'customer'], ['users', 'user', 'id', 'heart-handshake', 'phone']],
  [['بيانات', 'معلومات', 'تسجيل', 'استماره', 'ملف', 'مستند', 'ورق'], ['id', 'file-text', 'clipboard-check', 'user']],
  [['تصوير', 'صور', 'فيديو', 'كاميرا', 'photo', 'video'], ['camera', 'eye', 'file-text']],
  [['فريق', 'موظف', 'عمال', 'صنايعي', 'فني', 'مهندس', 'مقاول'], ['users', 'helmet', 'user', 'tools']],
  [['رساله', 'رسايل', 'واتس', 'ايميل', 'تواصل', 'استفسار', 'شكوي'], ['message', 'brand-whatsapp', 'mail', 'phone']],
  [['تسويق', 'اعلان', 'دعايه', 'مبيعات'], ['star', 'message', 'users', 'cash']],
  [['ضمان', 'خدمه', 'ما بعد البيع'], ['rosette-discount-check', 'tools', 'heart-handshake']],
  [['نجار', 'المونيوم', 'سباك', 'كهربا', 'محاره', 'سيراميك', 'رخام', 'بلاط', 'جبس', 'هدم', 'تكسير', 'تاسيس'], ['hammer', 'tools', 'ruler-measure', 'helmet']],
  [['اناره', 'اضاءه', 'نجف'], ['lamp', 'palette']],
  [['مطبخ', 'غرف', 'اوض', 'ستاير', 'سجاد'], ['sofa', 'armchair', 'ruler-measure', 'lamp']],
  [['شقه', 'فيلا', 'مبني', 'عماره', 'مشروع', 'محل', 'مكتب'], ['home', 'building', 'map-pin']],
  [['انهاء', 'ختام', 'نهائي', 'اغلاق', 'قفل'], ['rosette-discount-check', 'clipboard-check', 'star']],
  [['خامات', 'مواد', 'مشتريات', 'شراء', 'توريد', 'مخزن'], ['shopping-cart', 'package', 'truck', 'calculator']],
  [['توصيل', 'شحن', 'نقل'], ['truck', 'package', 'map-pin']],
  [['تنفيذ', 'تشطيب', 'تركيب', 'تصنيع', 'ورشه', 'صيان'], ['hammer', 'tools', 'helmet', 'paint']],
  [['دهان', 'نقاش'], ['paint', 'palette']],
  [['فرش', 'اثاث', 'مفروشات'], ['sofa', 'armchair', 'lamp']],
  [['تسليم', 'استلام', 'مفتاح'], ['key', 'package', 'rosette-discount-check', 'heart-handshake']],
  [['مراجع', 'اعتماد', 'موافق', 'جوده', 'فحص'], ['clipboard-check', 'rosette-discount-check', 'eye']],
  [['تقييم', 'رضا'], ['star', 'heart-handshake', 'message']],
]

const normalize = (text: string) => text.toLowerCase()
  .replace(/[\u064B-\u065F\u0640]/g, '')
  .replace(/[أإآ]/g, 'ا')
  .replace(/ة/g, 'ه')
  .replace(/ى/g, 'ي')

export function suggestStageIcons(name: string): string[] {
  const text = normalize(name)
  const icons = rules.filter(([words]) => words.some(w => text.includes(w))).flatMap(([, list]) => list)

  return [...new Set(icons.length || !text.trim() ? icons : ['flag', 'clipboard-check', 'file-text', 'calendar-event', 'star', 'users'])].map(icon => `tabler-${icon}`)
}
