<script lang="ts" setup>
import type { Notification } from '@layouts/types'

import avatar3 from '@images/avatars/avatar-3.png'
import avatar4 from '@images/avatars/avatar-4.png'
import avatar5 from '@images/avatars/avatar-5.png'
import paypal from '@images/cards/paypal-rounded.png'

const notifications = ref<Notification[]>([
  {
    id: 1,
    img: avatar4,
    title: 'تهانينا فلورا! 🎉',
    subtitle: 'فازت بشارة أفضل بائع للشهر',
    time: 'اليوم',
    isSeen: true,
  },
  {
    id: 2,
    text: 'توم هولاند',
    title: 'تم تسجيل مستخدم جديد.',
    subtitle: 'منذ 5 ساعات',
    time: 'أمس',
    isSeen: false,
  },
  {
    id: 3,
    img: avatar5,
    title: 'تم استلام رسالة جديدة 👋🏻',
    subtitle: 'لديك 10 رسائل غير مقروءة',
    time: '11 أغسطس',
    isSeen: true,
  },
  {
    id: 4,
    img: paypal,
    title: 'باي بال',
    subtitle: 'تم استلام الدفعة',
    time: '25 مايو',
    isSeen: false,
    color: 'error',
  },
  {
    id: 5,
    img: avatar3,
    title: 'تم استلام الطلب 📦',
    subtitle: 'تم استلام طلب جديد من جون',
    time: '19 مارس',
    isSeen: true,
  },
])

function removeNotification(notificationId: number) {
  notifications.value.forEach((item, index) => {
    if (notificationId === item.id)
      notifications.value.splice(index, 1)
  })
}

function markRead(notificationId: number[]) {
  notifications.value.forEach((item) => {
    notificationId.forEach((id) => {
      if (id === item.id)
        item.isSeen = true
    })
  })
}

function markUnRead(notificationId: number[]) {
  notifications.value.forEach((item) => {
    notificationId.forEach((id) => {
      if (id === item.id)
        item.isSeen = false
    })
  })
}

function handleNotificationClick(notification: Notification) {
  if (!notification.isSeen)
    markRead([notification.id])
}
</script>

<template>
  <Notifications
    :notifications="notifications"
    @remove="removeNotification"
    @read="markRead"
    @unread="markUnRead"
    @click:notification="handleNotificationClick"
  />
</template>
