export default [
  {
    title: 'Apps',
    icon: { icon: 'tabler-layout-grid-add' },
    children: [
      {
        title: 'Ecommerce',
        icon: { icon: 'tabler-shopping-cart-plus' },
        children: [
          {
            title: 'Dashboard',
            to: 'apps-ecommerce-dashboard',
          },
          {
            title: 'Product',
            children: [
              { title: 'List', to: 'apps-ecommerce-product-list' },
              { title: 'Add', to: 'apps-ecommerce-product-add' },
              { title: 'Category', to: 'apps-ecommerce-product-category-list' },
            ],
          },
          {
            title: 'Order',
            children: [
              { title: 'List', to: 'apps-ecommerce-order-list' },
              { title: 'Details', to: { name: 'apps-ecommerce-order-details-id', params: { id: '9042' } } },
            ],
          },
          {
            title: 'Customer',
            children: [
              { title: 'List', to: 'apps-ecommerce-customer-list' },
              { title: 'Details', to: { name: 'apps-ecommerce-customer-details-id', params: { id: 478426 } } },
            ],
          },
          {
            title: 'Manage Review',
            to: 'apps-ecommerce-manage-review',
          },
          {
            title: 'Referrals',
            to: 'apps-ecommerce-referrals',
          },
          {
            title: 'Settings',
            to: 'apps-ecommerce-settings',
          },
        ],
      },
      {
        title: 'Academy',
        icon: { icon: 'tabler-book' },
        children: [
          { title: 'Dashboard', to: 'apps-academy-dashboard' },
          { title: 'My Course', to: 'apps-academy-my-course' },
          { title: 'Course Details', to: 'apps-academy-course-details' },
        ],
      },
      {
        title: 'Logistics',
        icon: { icon: 'tabler-truck' },
        children: [
          { title: 'Dashboard', to: 'apps-logistics-dashboard' },
          { title: 'Fleet', to: 'apps-logistics-fleet' },
        ],
      },
      {
        title: 'Email',
        icon: { icon: 'tabler-mail' },
        to: 'apps-email',
      },
      {
        title: 'Chat',
        icon: { icon: 'tabler-message-circle' },
        to: 'apps-chat',
      },
      {
        title: 'Calendar',
        to: 'apps-calendar',
        icon: { icon: 'tabler-calendar' },
      },
      {
        title: 'Kanban',
        icon: { icon: 'tabler-layout-kanban' },
        to: 'apps-kanban',
      },
      {
        title: 'Invoice',
        icon: { icon: 'tabler-file-dollar' },
        children: [
          { title: 'List', to: 'apps-invoice-list' },
          { title: 'Preview', to: { name: 'apps-invoice-preview-id', params: { id: '5036' } } },
          { title: 'Edit', to: { name: 'apps-invoice-edit-id', params: { id: '5036' } } },
          { title: 'Add', to: 'apps-invoice-add' },
        ],
      },
      {
        title: 'User',
        icon: { icon: 'tabler-users' },
        children: [
          { title: 'List', to: 'apps-user-list' },
          { title: 'View', to: { name: 'apps-user-view-id', params: { id: 21 } } },
        ],
      },
      {
        title: 'الأدوار والصلاحيات',
        icon: { icon: 'tabler-settings' },
        children: [
          { title: 'الأدوار', to: 'apps-roles' },
          { title: 'الصلاحيات', to: 'apps-permissions' },
        ],
      },
      {
        title: 'إدارة العملاء',
        icon: { icon: 'tabler-users' },
        children: [
          { title: 'العملاء', href: '/clients' },
          { title: 'إضافة جديد', href: '/clients/create' },
        ],
      },
      {
        title: 'إدارة العمل',
        icon: { icon: 'tabler-briefcase' },
        children: [
          { title: 'الملفات', href: '/work/projects' },
          { title: 'المهام', href: '/work/tasks' },
          { title: 'العقود', href: '/work/contracts' },
          { title: 'سجلات الوقت', href: '/work/timesheet' },
          { title: 'الخرائط الزمنية', href: '/work/roadmap' },
          { title: 'مؤشرات الأداء', href: '/kpis' },
        ],
      },
      {
        title: 'الموارد البشرية',
        icon: { icon: 'tabler-user-circle' },
        children: [
          { title: 'الموظفين', href: '/hr/employees' },
          { title: 'الأقسام', href: '/hr/departments' },
          { title: 'المسميات الوظيفية', href: '/hr/designations' },
          { title: 'الورديات', href: '/hr/shifts' },
          { title: 'الإجازات', href: '/hr/leaves' },
          { title: 'الحضور', href: '/hr/attendance' },
          { title: 'الرواتب', href: '/hr/salaries' },
        ],
      },
      {
        title: 'الطلبات والأذونات',
        icon: { icon: 'tabler-file-check' },
        children: [
          { title: 'طلبات الأذونات', href: '/hr/permission-requests' },
          { title: 'طلبات الإجازات القصيرة', href: '/hr/short-leave-requests' },
          { title: 'طلبات السلف', href: '/hr/salary-advance-requests' },
        ],
      },
      {
        title: 'إدارة المالية',
        icon: { icon: 'tabler-currency-dollar' },
        children: [
          { title: 'لوحة المالية', href: '/finance' },
          { title: 'الذكاء المالي', href: '/finance/ai-cfo' },
          { title: 'دليل الحسابات', href: '/finance/chart-of-accounts' },
          { title: 'قيود اليومية', href: '/finance/journal-entries' },
          { title: 'الفواتير', href: '/finance/invoices' },
          { title: 'المدفوعات', href: '/finance/payments' },
          { title: 'المصروفات', href: '/finance/expenses' },
          { title: 'الحسابات المصرفية', href: '/finance/bank-accounts' },
          { title: 'التقارير المالية', href: '/finance/reports/trial-balance' },
        ],
      },
    ],
  },
]
