<script setup lang="ts">
interface Props {
  userData: any
  stats?: any
}

const props = withDefaults(defineProps<Props>(), {
  stats: () => ({
    projects: { total: 0, completed: 0, active: 0 },
    tasks: { total: 0, completed: 0, pending: 0, in_progress: 0 },
    attendance: { total_days: 0, present_days: 0, absent_days: 0, attendance_rate: 0 },
    salary: { latest: null, total_count: 0 },
  }),
})

const stats = computed(() => props.stats || {
  projects: { total: 0, completed: 0, active: 0 },
  tasks: { total: 0, completed: 0, pending: 0, in_progress: 0 },
  attendance: { total_days: 0, present_days: 0, absent_days: 0, attendance_rate: 0 },
  salary: { latest: null, total_count: 0 },
})

const isUserInfoEditDialogVisible = ref(false)

// 👉 Role variant resolver
function resolveUserRoleVariant(role: string) {
  const roleMap: Record<string, { color: string; icon: string }> = {
    superadmin: { color: 'error', icon: 'tabler-shield-check' },
    admin: { color: 'secondary', icon: 'tabler-server-2' },
    staff: { color: 'info', icon: 'tabler-user' },
    employee: { color: 'primary', icon: 'tabler-user' },
    client: { color: 'success', icon: 'tabler-users' },
    subscriber: { color: 'warning', icon: 'tabler-user' },
    author: { color: 'success', icon: 'tabler-circle-check' },
    maintainer: { color: 'primary', icon: 'tabler-chart-pie-2' },
    editor: { color: 'info', icon: 'tabler-pencil' },
  }

  return roleMap[role] || { color: 'primary', icon: 'tabler-user' }
}

function resolveStatusVariant(status: string) {
  const statusMap: Record<string, string> = {
    active: 'success',
    inactive: 'error',
    pending: 'warning',
    suspended: 'secondary',
  }

  return statusMap[status] || 'primary'
}

function getStatusLabel(status: string) {
  const statusMap: Record<string, string> = {
    active: 'نشط',
    inactive: 'غير نشط',
    pending: 'قيد الانتظار',
    suspended: 'معلق',
  }

  return statusMap[status] || 'غير محدد'
}
</script>

<template>
  <VRow>
    <!-- SECTION User Details -->
    <VCol cols="12">
      <VCard v-if="props.userData">
        <VCardText class="text-center pt-12">
          <!-- 👉 Avatar -->
          <VAvatar
            rounded
            :size="100"
            :color="!props.userData.profile_picture ? 'primary' : undefined"
            :variant="!props.userData.profile_picture ? 'tonal' : undefined"
          >
            <VImg
              v-if="props.userData.profile_picture"
              :src="props.userData.profile_picture"
            />
            <span
              v-else
              class="text-5xl font-weight-medium"
            >
              {{ avatarText(props.userData.name || props.userData.first_name || 'U') }}
            </span>
          </VAvatar>

          <!-- 👉 User name -->
          <h5 class="text-h5 mt-4">
            {{ props.userData.name || `${props.userData.first_name || ''} ${props.userData.last_name || ''}`.trim() }}
          </h5>

          <!-- 👉 Role and Status chips -->
          <div class="d-flex gap-2 justify-center align-center flex-wrap mt-4">
            <VChip
              label
              :color="resolveUserRoleVariant(props.userData.role).color"
              size="small"
            >
              {{ props.userData.roles?.[0]?.name_ar || props.userData.roles?.[0]?.name || props.userData.role }}
            </VChip>
            <VChip
              label
              :color="resolveStatusVariant(props.userData.status)"
              size="small"
            >
              {{ getStatusLabel(props.userData.status) }}
            </VChip>
          </div>
        </VCardText>

        <VCardText>
          <div class="d-flex justify-space-around gap-x-6 gap-y-2 flex-wrap mb-6">
            <!-- 👉 Projects -->
            <div class="d-flex align-center">
              <VAvatar
                :size="40"
                rounded
                color="primary"
                variant="tonal"
                class="me-4"
              >
                <VIcon
                  icon="tabler-folder"
                  size="24"
                />
              </VAvatar>
              <div>
                <h5 class="text-h5">
                  {{ stats.projects.total }}
                </h5>
                <span class="text-sm">المشاريع</span>
              </div>
            </div>

            <!-- 👉 Tasks -->
            <div class="d-flex align-center">
              <VAvatar
                :size="40"
                rounded
                color="info"
                variant="tonal"
                class="me-4"
              >
                <VIcon
                  icon="tabler-checklist"
                  size="24"
                />
              </VAvatar>
              <div>
                <h5 class="text-h5">
                  {{ stats.tasks.completed }}
                </h5>
                <span class="text-sm">المهام المكتملة</span>
              </div>
            </div>

            <!-- 👉 Attendance -->
            <div class="d-flex align-center">
              <VAvatar
                :size="40"
                rounded
                color="success"
                variant="tonal"
                class="me-4"
              >
                <VIcon
                  icon="tabler-calendar-check"
                  size="24"
                />
              </VAvatar>
              <div>
                <h5 class="text-h5">
                  {{ stats.attendance.attendance_rate }}%
                </h5>
                <span class="text-sm">نسبة الحضور</span>
              </div>
            </div>
          </div>

          <!-- 👉 Details -->
          <h5 class="text-h5">
            التفاصيل
          </h5>

          <VDivider class="my-4" />

          <!-- 👉 User Details list -->
          <VList class="card-list mt-2">
            <VListItem v-if="props.userData.employee_code">
              <VListItemTitle>
                <h6 class="text-h6">
                  رقم الموظف:
                  <div class="d-inline-block text-body-1">
                    {{ props.userData.employee_code }}
                  </div>
                </h6>
              </VListItemTitle>
            </VListItem>

            <VListItem v-if="props.userData.email">
              <VListItemTitle>
                <h6 class="text-h6">
                  البريد الإلكتروني:
                  <div class="d-inline-block text-body-1">
                    {{ props.userData.email }}
                  </div>
                </h6>
              </VListItemTitle>
            </VListItem>

            <VListItem v-if="props.userData.phone">
              <VListItemTitle>
                <h6 class="text-h6">
                  الهاتف:
                  <div class="d-inline-block text-body-1">
                    {{ props.userData.phone }}
                  </div>
                </h6>
              </VListItemTitle>
            </VListItem>

            <VListItem v-if="props.userData.department">
              <VListItemTitle>
                <h6 class="text-h6">
                  القسم:
                  <div class="d-inline-block text-body-1">
                    {{ props.userData.department.name_ar || props.userData.department.name }}
                  </div>
                </h6>
              </VListItemTitle>
            </VListItem>

            <VListItem v-if="props.userData.designation">
              <VListItemTitle>
                <h6 class="text-h6">
                  المسمى الوظيفي:
                  <div class="d-inline-block text-body-1">
                    {{ props.userData.designation.name_ar || props.userData.designation.name }}
                  </div>
                </h6>
              </VListItemTitle>
            </VListItem>

            <VListItem v-if="props.userData.branch">
              <VListItemTitle>
                <h6 class="text-h6 d-flex align-center gap-2">
                  الفرع:
                  <BranchChip
                    :branch-id="props.userData.branch.id"
                    :name="props.userData.branch.name_ar || props.userData.branch.name"
                  />
                </h6>
              </VListItemTitle>
            </VListItem>

            <VListItem v-if="props.userData.joining_date">
              <VListItemTitle>
                <h6 class="text-h6">
                  تاريخ الانضمام:
                  <div class="d-inline-block text-body-1">
                    {{ props.userData.joining_date }}
                  </div>
                </h6>
              </VListItemTitle>
            </VListItem>

            <VListItem v-if="props.userData.employment_type">
              <VListItemTitle>
                <h6 class="text-h6">
                  نوع التوظيف:
                  <div class="d-inline-block text-body-1">
                    {{ props.userData.employment_type }}
                  </div>
                </h6>
              </VListItemTitle>
            </VListItem>

            <VListItem v-if="props.userData.address">
              <VListItemTitle>
                <h6 class="text-h6">
                  العنوان:
                  <div class="d-inline-block text-body-1">
                    {{ props.userData.address }}{{ props.userData.city ? `, ${props.userData.city}` : '' }}
                  </div>
                </h6>
              </VListItemTitle>
            </VListItem>

            <VListItem v-if="props.stats.salary?.latest">
              <VListItemTitle>
                <h6 class="text-h6">
                  آخر راتب:
                  <div class="d-inline-block text-body-1">
                    {{ props.stats.salary.latest.amount }} جنيه مصري ({{ props.stats.salary.latest.month }}/{{ props.stats.salary.latest.year }})
                  </div>
                </h6>
              </VListItemTitle>
            </VListItem>
          </VList>
        </VCardText>

        <!-- 👉 Edit button -->
        <VCardText class="d-flex justify-center gap-x-4">
          <VBtn
            variant="elevated"
            prepend-icon="tabler-pencil"
            @click="isUserInfoEditDialogVisible = true"
          >
            تعديل
          </VBtn>
        </VCardText>
      </VCard>
    </VCol>
    <!-- !SECTION -->

    <!-- SECTION Statistics Widgets -->
    <VCol cols="12">
      <VCard>
        <VCardTitle>
          <h5 class="text-h5">
            الإحصائيات
          </h5>
        </VCardTitle>
        <VDivider />
        <VCardText>
          <VRow>
            <!-- Projects Widget -->
            <VCol cols="12" sm="6" md="3">
              <VCard variant="tonal" color="primary">
                <VCardText>
                  <div class="d-flex align-center justify-space-between">
                    <div>
                      <h6 class="text-h6 mb-1">
                        المشاريع
                      </h6>
                      <div class="d-flex align-center gap-2">
                        <h4 class="text-h4">
                          {{ stats.projects.total }}
                        </h4>
                        <VChip
                          size="small"
                          color="success"
                        >
                          {{ stats.projects.active }} نشط
                        </VChip>
                      </div>
                    </div>
                    <VIcon
                      icon="tabler-folder"
                      size="40"
                      color="primary"
                    />
                  </div>
                </VCardText>
              </VCard>
            </VCol>

            <!-- Tasks Widget -->
            <VCol cols="12" sm="6" md="3">
              <VCard variant="tonal" color="info">
                <VCardText>
                  <div class="d-flex align-center justify-space-between">
                    <div>
                      <h6 class="text-h6 mb-1">
                        المهام
                      </h6>
                      <div class="d-flex align-center gap-2">
                        <h4 class="text-h4">
                          {{ stats.tasks.completed }}
                        </h4>
                        <span class="text-body-2">
                          من {{ stats.tasks.total }}
                        </span>
                      </div>
                    </div>
                    <VIcon
                      icon="tabler-checklist"
                      size="40"
                      color="info"
                    />
                  </div>
                </VCardText>
              </VCard>
            </VCol>

            <!-- Attendance Widget -->
            <VCol cols="12" sm="6" md="3">
              <VCard variant="tonal" color="success">
                <VCardText>
                  <div class="d-flex align-center justify-space-between">
                    <div>
                      <h6 class="text-h6 mb-1">
                        الحضور
                      </h6>
                      <div class="d-flex align-center gap-2">
                        <h4 class="text-h4">
                          {{ stats.attendance.attendance_rate }}%
                        </h4>
                        <span class="text-body-2">
                          {{ stats.attendance.present_days }}/{{ stats.attendance.total_days }}
                        </span>
                      </div>
                    </div>
                    <VIcon
                      icon="tabler-calendar-check"
                      size="40"
                      color="success"
                    />
                  </div>
                </VCardText>
              </VCard>
            </VCol>

            <!-- Salary Widget -->
            <VCol v-if="stats.salary" cols="12" sm="6" md="3">
              <VCard variant="tonal" color="warning">
                <VCardText>
                  <div class="d-flex align-center justify-space-between">
                    <div>
                      <h6 class="text-h6 mb-1">
                        الرواتب
                      </h6>
                      <div class="d-flex align-center gap-2">
                        <h4 class="text-h4">
                          {{ stats.salary.latest ? stats.salary.latest.amount : '0' }}
                        </h4>
                        <span class="text-body-2">
                          {{ stats.salary.total_count }} راتب
                        </span>
                      </div>
                    </div>
                    <VIcon
                      icon="tabler-wallet"
                      size="40"
                      color="warning"
                    />
                  </div>
                </VCardText>
              </VCard>
            </VCol>
          </VRow>
        </VCardText>
      </VCard>
    </VCol>
    <!-- !SECTION -->
  </VRow>

  <!-- 👉 Edit user info dialog -->
  <UserInfoEditDialog
    v-model:isDialogVisible="isUserInfoEditDialogVisible"
    :user-data="props.userData"
  />
</template>

<style lang="scss" scoped>
.card-list {
  --v-card-list-gap: 0.5rem;
}

.text-capitalize {
  text-transform: capitalize !important;
}
</style>
