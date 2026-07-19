<template>
  <div class="tl-root">

    <!-- ── Toast ─────────────────────────────────────────────────────── -->
    <Transition name="tl-toast-fade">
      <div
        v-if="toast.show"
        :class="['tl-toast', toast.type === 'error' ? 'tl-toast-error' : 'tl-toast-success']"
      >{{ toast.message }}</div>
    </Transition>

    <!-- ── Main three-pane layout ─────────────────────────────────────── -->
    <div class="tl-layout">

      <!-- LEFT: project sidebar ────────────────────────────────────────── -->
      <div v-show="projSidebarOpen" class="tl-sidebar">
        <div class="tl-sidebar-header">
          <div class="tl-projects-label">Projects</div>
          <button class="tl-new-proj-btn" @click="openProjectModal">
            <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
            New project
          </button>
        </div>

        <div class="tl-project-list">
          <div v-if="projectsLoading" class="tl-proj-skeleton">
            <div v-for="n in 3" :key="n" class="tl-proj-skel-item"></div>
          </div>
          <div v-else-if="projects.length === 0" class="tl-proj-empty">No projects yet</div>
          <div
            v-for="project in projects"
            :key="project.id"
            :class="['tl-project-item', { 'tl-project-active': project.id === activeProjectId }]"
            @click="selectProject(project)"
            @mouseenter="hoveredProjectId = project.id"
            @mouseleave="hoveredProjectId = null"
          >
            <div class="tl-proj-dot" :style="{ background: projectColor(project) }"></div>
            <span class="tl-proj-name">{{ project.name }}</span>
            <span class="tl-proj-count">{{ project.tasks_count }}</span>
            <button
              v-show="hoveredProjectId === project.id"
              class="tl-proj-del-btn"
              @click.stop="deleteProject(project)"
              title="Delete project"
            >✕</button>
          </div>
        </div>
      </div>

      <!-- MIDDLE: task area ────────────────────────────────────────────── -->
      <div class="tl-main">

        <!-- Toolbar -->
        <div class="tl-toolbar">
          <button class="tw-sidebar-toggle" @click="projSidebarOpen = !projSidebarOpen" :title="projSidebarOpen ? 'Hide projects' : 'Show projects'">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="2"/><line x1="9" y1="3" x2="9" y2="21"/></svg>
            Projects
          </button>
          <span class="tl-proj-title">{{ activeProject?.name || 'Select a project' }}</span>

          <div class="tl-search-wrap">
            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="var(--text-tertiary)" stroke-width="2" class="tl-search-icon"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
            <input
              v-model="searchQuery"
              type="text"
              placeholder="Search tasks..."
              class="tl-search-input"
            />
          </div>

          <select v-model="filterStatus" class="tl-filter-select">
            <option value="">All statuses</option>
            <option value="Todo">To do</option>
            <option value="In Progress">In progress</option>
            <option value="Done">Done</option>
          </select>

          <input v-model="filterDate" type="date" class="tl-filter-date" />

          <button class="tl-btn-secondary tl-btn-sm" @click="clearFilters">Clear filters</button>

          <button
            class="tl-btn-primary tl-btn-sm tl-add-task-btn"
            @click="openAddTaskModal"
            :disabled="!activeProjectId"
          >
            <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
            Add task
          </button>
        </div>

        <!-- Task area (scrollable) -->
        <div class="tl-task-area">

          <!-- No project selected -->
          <div v-if="!activeProjectId" class="tl-empty-state">
            <div class="tl-empty-icon">📋</div>
            <div class="tl-empty-title">No project selected</div>
            <div class="tl-empty-sub">Choose a project from the sidebar or create a new one</div>
          </div>

          <!-- Loading tasks -->
          <div v-else-if="tasksLoading" class="tl-tasks-skeleton">
            <div v-for="n in 5" :key="n" class="tl-task-skel"></div>
          </div>

          <!-- No tasks match filter -->
          <div v-else-if="filteredTasks.length === 0" class="tl-empty-state">
            <div class="tl-empty-icon">📋</div>
            <div class="tl-empty-title">No tasks yet</div>
            <div class="tl-empty-sub">Add a task to get started</div>
            <button class="tl-btn-primary tl-btn-sm" @click="openAddTaskModal">+ Add task</button>
          </div>

          <!-- Task groups: IN PROGRESS → TO DO → DONE -->
          <template v-else>
            <div
              v-for="group in taskGroups"
              :key="group.status"
              class="tl-group"
            >
              <div class="tl-group-header">
                <span class="tl-group-label">{{ group.label }}</span>
                <span class="tl-group-count">{{ group.tasks.length }}</span>
              </div>

              <div v-if="group.tasks.length === 0" class="tl-group-empty">No tasks</div>

              <div
                v-for="task in group.tasks"
                :key="task.id"
                class="tl-task-row"
                @click="openDetail(task)"
                @mouseenter="hoveredTaskId = task.id"
                @mouseleave="hoveredTaskId = null"
                :style="hoveredTaskId === task.id ? { boxShadow: '0 2px 8px rgba(0,0,0,.08)' } : {}"
              >
                <!-- Circular checkbox -->
                <div
                  :class="['tl-checkbox', { 'tl-checkbox-done': task.status === 'Done' }]"
                  @click.stop="toggleDone(task)"
                  :title="task.status === 'Done' ? 'Mark as to do' : 'Mark as done'"
                >
                  <svg v-if="task.status === 'Done'" width="9" height="9" viewBox="0 0 24 24" fill="none" stroke="white" stroke-width="3">
                    <polyline points="20 6 9 17 4 12"/>
                  </svg>
                </div>

                <!-- Name + description -->
                <div class="tl-task-info">
                  <div :class="['tl-task-name', { 'tl-task-name-done': task.status === 'Done' }]">{{ task.name }}</div>
                  <div v-if="task.description" class="tl-task-desc">{{ task.description }}</div>
                </div>

                <!-- Priority badge -->
                <span class="tl-priority-badge" :style="priorityStyle(task.priority)">{{ task.priority.toUpperCase() }}</span>

                <!-- Due date -->
                <span
                  v-if="task.due_date"
                  :class="['tl-due-date', { 'tl-due-overdue': isOverdue(task) }]"
                >{{ isOverdue(task) ? '⚠ ' : '' }}{{ task.due_date }}</span>

                <!-- Comment count -->
                <span v-if="task.comments_count > 0" class="tl-comment-count">💬 {{ task.comments_count }}</span>

                <!-- Action buttons -->
                <button class="tl-task-action-btn" @click.stop="openEditTaskModal(task)" title="Edit">✏</button>
                <button class="tl-task-action-btn tl-task-del-btn" @click.stop="deleteTask(task)" title="Delete">🗑</button>
              </div>
            </div>
          </template>

        </div><!-- /tl-task-area -->
      </div><!-- /tl-main -->

      <!-- RIGHT: detail panel (slide in from right) ────────────────────── -->
      <div class="tl-detail-panel" :style="{ width: detailTask ? '320px' : '0' }">

        <!-- Header (fixed) -->
        <div class="tl-detail-header">
          <span class="tl-detail-header-title">Task detail</span>
          <button class="tl-detail-close" @click="closeDetail">&#x2715;</button>
        </div>

        <!-- Scrollable content -->
        <div class="tl-detail-content" v-if="detailTask" ref="detailContentRef">

          <!-- Title -->
          <div class="tl-detail-name">{{ detailTask.name }}</div>

          <!-- Status + Priority + Due date badges -->
          <div class="tl-detail-badges">
            <span class="tl-status-badge" :style="statusStyle(detailTask.status)">{{ statusLabel(detailTask.status) }}</span>
            <span class="tl-priority-badge tl-badge-sm" :style="priorityStyle(detailTask.priority)">{{ detailTask.priority.toUpperCase() }}</span>
            <span v-if="detailTask.due_date" class="tl-due-badge">Due {{ detailTask.due_date }}</span>
          </div>

          <!-- Description -->
          <div v-if="detailTask.description" class="tl-detail-desc">{{ detailTask.description }}</div>

          <!-- Subtasks -->
          <template v-if="detailTaskSubtasks.length">
            <div class="tl-section-label">Subtasks</div>
            <div v-for="(sub, i) in detailTaskSubtasks" :key="i" class="tl-subtask-row">
              <div class="tl-subtask-dot"></div>
              <span class="tl-subtask-text">{{ sub }}</span>
            </div>
            <div class="tl-subtask-spacer"></div>
          </template>

          <!-- Comments section -->
          <div class="tl-section-label">Comments ({{ taskComments.length }})</div>

          <div v-if="commentsLoading" class="tl-comments-loading">Loading...</div>

          <template v-else>
            <div v-if="taskComments.length === 0" class="tl-comments-empty">No comments yet. Be the first to comment.</div>
            <div v-for="comment in taskComments" :key="comment.id" class="tl-comment">
              <div class="tl-comment-header">
                <div class="tl-comment-avatar">{{ comment.author.charAt(0).toUpperCase() }}</div>
                <span class="tl-comment-author">{{ comment.author }}</span>
                <span class="tl-comment-date">{{ fmtCommentDate(comment.created_at) }}</span>
              </div>
              <div class="tl-comment-text">{{ comment.content }}</div>
            </div>
          </template>

        </div><!-- /tl-detail-content -->

        <!-- Fixed comment footer -->
        <div class="tl-comment-footer" v-if="detailTask">
          <div class="tl-comment-box" :class="{ 'tl-comment-box-focused': commentFocused }">
            <textarea
              v-model="newComment"
              placeholder="Add a comment..."
              rows="3"
              class="tl-comment-textarea"
              @focus="commentFocused = true"
              @blur="commentFocused = false"
              @keydown.ctrl.enter.prevent="postComment"
            ></textarea>
            <div class="tl-comment-actions">
              <label class="tl-attach-label" title="Attach image">
                <input type="file" accept="image/*" multiple style="display:none;" @change="handleAttach">
                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>
                Image
              </label>
              <label class="tl-attach-label" title="Attach file">
                <input type="file" multiple style="display:none;" @change="handleAttach">
                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21.44 11.05l-9.19 9.19a6 6 0 0 1-8.49-8.49l9.19-9.19a4 4 0 0 1 5.66 5.66l-9.2 9.19a2 2 0 0 1-2.83-2.83l8.49-8.48"/></svg>
                File
              </label>
              <button
                class="tl-btn-primary tl-btn-sm tl-post-btn"
                @click="postComment"
                :disabled="postingComment || !newComment.trim()"
              >Post comment</button>
            </div>
          </div>
        </div><!-- /tl-comment-footer -->

      </div><!-- /tl-detail-panel -->

    </div><!-- /tl-layout -->

    <!-- ── PROJECT MODAL ──────────────────────────────────────────────── -->
    <Teleport to="body">
      <div v-if="showProjectModal" class="tl-modal-backdrop" @click.self="closeProjectModal">
        <div class="tl-modal" style="width:340px;">
          <div class="tl-modal-title">New project</div>
          <input
            v-model="projectForm.name"
            ref="projectNameInput"
            type="text"
            placeholder="Project name"
            class="tl-form-input"
            @keydown.enter="saveProject"
          />
          <textarea
            v-model="projectForm.description"
            placeholder="Description (optional)"
            class="tl-form-textarea"
            rows="3"
          ></textarea>
          <div class="tl-modal-footer">
            <button class="tl-btn-secondary tl-btn-sm" @click="closeProjectModal">Cancel</button>
            <button class="tl-btn-primary tl-btn-sm" @click="saveProject" :disabled="saving">Create</button>
          </div>
        </div>
      </div>
    </Teleport>

    <!-- ── TASK MODAL (add / edit) ────────────────────────────────────── -->
    <Teleport to="body">
      <div v-if="showTaskModal" class="tl-modal-backdrop" @click.self="closeTaskModal">
        <div class="tl-modal" style="width:420px;">
          <div class="tl-modal-title">
            {{ taskModalMode === 'edit' ? 'Edit task' : `Add task${activeProject ? ' to ' + activeProject.name : ''}` }}
          </div>
          <input
            v-model="taskForm.name"
            ref="taskNameInput"
            type="text"
            placeholder="Task name *"
            class="tl-form-input"
          />
          <textarea
            v-model="taskForm.description"
            placeholder="Description"
            class="tl-form-textarea"
            rows="3"
          ></textarea>
          <div class="tl-task-form-grid">
            <div>
              <label class="tl-form-label">Due date</label>
              <input v-model="taskForm.due_date" type="date" class="tl-form-input" />
            </div>
            <div>
              <label class="tl-form-label">Priority</label>
              <select v-model="taskForm.priority" class="tl-form-select">
                <option>Low</option>
                <option>Medium</option>
                <option>High</option>
                <option>Urgent</option>
              </select>
            </div>
          </div>
          <div v-if="taskModalMode === 'edit'" style="margin-bottom:10px;">
            <label class="tl-form-label">Status</label>
            <select v-model="taskForm.status" class="tl-form-select">
              <option value="Todo">To do</option>
              <option value="In Progress">In progress</option>
              <option value="Done">Done</option>
            </select>
          </div>
          <label class="tl-form-label" style="margin-top:8px;">Subtasks (one per line)</label>
          <textarea
            v-model="taskForm.subtasks"
            placeholder="Draft outline&#10;Write article&#10;Get QA review"
            class="tl-form-textarea"
            rows="3"
          ></textarea>
          <div v-if="modalError" class="tl-modal-error">{{ modalError }}</div>
          <div class="tl-modal-footer">
            <button class="tl-btn-secondary tl-btn-sm" @click="closeTaskModal">Cancel</button>
            <button class="tl-btn-primary tl-btn-sm" @click="saveTask" :disabled="saving">
              {{ taskModalMode === 'edit' ? 'Save' : 'Add task' }}
            </button>
          </div>
        </div>
      </div>
    </Teleport>

  </div>
</template>

<script setup>
import { ref, reactive, computed, onMounted, nextTick } from 'vue'
import { useApi } from '@/composables/useApi.js'
import { useBreakpoint } from '@/composables/useBreakpoint.js'

const api = useApi()
const { isDesktop } = useBreakpoint()
const projSidebarOpen = ref(isDesktop.value)

// ── State ─────────────────────────────────────────────────────────────────────

const projects         = ref([])
const tasks            = ref([])
const activeProjectId  = ref(null)
const projectsLoading  = ref(false)
const tasksLoading     = ref(false)
const hoveredProjectId = ref(null)
const hoveredTaskId    = ref(null)
const detailTask       = ref(null)
const saving           = ref(false)
const modalError       = ref('')

const searchQuery  = ref('')
const filterStatus = ref('')
const filterDate   = ref('')

const showProjectModal = ref(false)
const showTaskModal    = ref(false)
const taskModalMode    = ref('create')
const editingTaskId    = ref(null)

const projectForm = reactive({ name: '', description: '' })
const taskForm    = reactive({ name: '', description: '', priority: 'Medium', due_date: '', subtasks: '', status: 'Todo' })

const toast = reactive({ show: false, message: '', type: 'success' })

const projectNameInput = ref(null)
const taskNameInput    = ref(null)
const detailContentRef = ref(null)

// Comments state
const taskComments    = ref([])
const commentsLoading = ref(false)
const newComment      = ref('')
const commentFocused  = ref(false)
const postingComment  = ref(false)

// ── Constants ─────────────────────────────────────────────────────────────────

const PROJECT_COLORS = ['#E07B39', '#dc2626', '#059669', '#7c3aed', '#d97706', '#0891b2']

const PRIORITY_STYLES = {
  Low:    { bg: 'var(--bg-tertiary)', color: 'var(--text-tertiary)' },
  Medium: { bg: '#e8f4ff',            color: '#0052cc' },
  High:   { bg: '#fff3cd',            color: '#856404' },
  Urgent: { bg: '#fce8e8',            color: 'var(--danger)' },
}

const STATUS_STYLES = {
  'Todo':        { bg: 'var(--bg-secondary)', color: 'var(--text-secondary)' },
  'In Progress': { bg: '#fff4ee',              color: 'var(--accent)' },
  'Done':        { bg: '#e9f9f0',              color: 'var(--success)' },
}

const STATUS_LABELS = {
  'Todo':        'To do',
  'In Progress': 'In progress',
  'Done':        'Done',
}

const GROUP_ORDER = [
  { status: 'In Progress', label: 'IN PROGRESS' },
  { status: 'Todo',        label: 'TO DO' },
  { status: 'Done',        label: 'DONE' },
]

// ── Computed ──────────────────────────────────────────────────────────────────

const activeProject = computed(() =>
  projects.value.find(p => p.id === activeProjectId.value) ?? null
)

const filteredTasks = computed(() => {
  const q   = searchQuery.value.toLowerCase()
  const st  = filterStatus.value
  const due = filterDate.value
  return tasks.value.filter(t => {
    if (q  && !t.name.toLowerCase().includes(q)) return false
    if (st && t.status !== st)                   return false
    if (due && t.due_date !== due)               return false
    return true
  })
})

const taskGroups = computed(() =>
  GROUP_ORDER.map(g => ({
    ...g,
    tasks: filteredTasks.value.filter(t => t.status === g.status),
  }))
)

const today = computed(() => new Date().toISOString().slice(0, 10))

const detailTaskSubtasks = computed(() => {
  if (!detailTask.value?.subtasks) return []
  return Array.isArray(detailTask.value.subtasks) ? detailTask.value.subtasks : []
})

// ── Helpers ───────────────────────────────────────────────────────────────────

const projectColor  = (p)  => PROJECT_COLORS[(p.id - 1) % PROJECT_COLORS.length]
const priorityStyle = (p)  => { const s = PRIORITY_STYLES[p] || PRIORITY_STYLES.Medium; return { background: s.bg, color: s.color } }
const statusStyle   = (s)  => { const st = STATUS_STYLES[s]  || STATUS_STYLES['Todo'];  return { background: st.bg, color: st.color } }
const statusLabel   = (s)  => STATUS_LABELS[s] || s
const isOverdue     = (t)  => t.due_date && t.due_date < today.value && t.status !== 'Done'

const fmtCommentDate = (ts) => {
  if (!ts) return ''
  try {
    return new Date(ts).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' })
  } catch {
    return ts.slice(0, 10)
  }
}

let toastTimer = null
const showToast = (message, type = 'success') => {
  if (toastTimer) clearTimeout(toastTimer)
  Object.assign(toast, { show: true, message, type })
  toastTimer = setTimeout(() => { toast.show = false }, 4000)
}

// ── Data loading ──────────────────────────────────────────────────────────────

const loadProjects = async () => {
  projectsLoading.value = true
  try {
    const res = await api.get('task-projects')
    if (res.success) {
      projects.value = res.data?.projects ?? []
      if (!activeProjectId.value && projects.value.length > 0) {
        selectProject(projects.value[0])
      }
    }
  } finally {
    projectsLoading.value = false
  }
}

const loadTasks = async () => {
  if (!activeProjectId.value) return
  tasksLoading.value = true
  try {
    const res = await api.get(`tasks?project_id=${activeProjectId.value}`)
    if (res.success) {
      tasks.value = res.data?.tasks ?? []
    }
  } finally {
    tasksLoading.value = false
  }
}

const loadComments = async (taskId) => {
  commentsLoading.value = true
  taskComments.value    = []
  try {
    const res = await api.get(`tasks/${taskId}/comments`)
    if (res.success) {
      taskComments.value = res.data?.comments ?? []
    }
  } finally {
    commentsLoading.value = false
  }
}

// ── Project actions ───────────────────────────────────────────────────────────

const selectProject = (project) => {
  if (activeProjectId.value === project.id) return
  activeProjectId.value = project.id
  tasks.value           = []
  detailTask.value      = null
  taskComments.value    = []
  clearFilters()
  loadTasks()
}

const openProjectModal = () => {
  projectForm.name        = ''
  projectForm.description = ''
  showProjectModal.value  = true
  nextTick(() => projectNameInput.value?.focus())
}

const closeProjectModal = () => { showProjectModal.value = false }

const saveProject = async () => {
  if (!projectForm.name.trim()) return
  saving.value = true
  try {
    const res = await api.post('task-projects', {
      name:        projectForm.name.trim(),
      description: projectForm.description.trim(),
    })
    if (res.success) {
      projects.value.push(res.data)
      closeProjectModal()
      selectProject(res.data)
      showToast('Project created.')
    } else {
      showToast(res.message || 'Could not create project.', 'error')
    }
  } finally {
    saving.value = false
  }
}

const deleteProject = async (project) => {
  const taskCount = project.tasks_count ?? 0
  const msg = `Delete project "${project.name}"?` +
    (taskCount > 0 ? ` This will also delete ${taskCount} task(s).` : '')
  if (!confirm(msg)) return
  try {
    const res = await api.del(`task-projects/${project.id}`)
    if (res.success) {
      projects.value = projects.value.filter(p => p.id !== project.id)
      if (activeProjectId.value === project.id) {
        activeProjectId.value = null
        tasks.value           = []
        detailTask.value      = null
        taskComments.value    = []
        if (projects.value.length > 0) selectProject(projects.value[0])
      }
      showToast('Project deleted.')
    } else {
      showToast(res.message || 'Could not delete project.', 'error')
    }
  } catch {
    showToast('Could not delete project.', 'error')
  }
}

// ── Task actions ──────────────────────────────────────────────────────────────

const openAddTaskModal = () => {
  if (!activeProjectId.value) return
  taskModalMode.value  = 'create'
  editingTaskId.value  = null
  taskForm.name        = ''
  taskForm.description = ''
  taskForm.priority    = 'Medium'
  taskForm.due_date    = ''
  taskForm.subtasks    = ''
  modalError.value     = ''
  showTaskModal.value  = true
  nextTick(() => taskNameInput.value?.focus())
}

const openEditTaskModal = (task) => {
  taskModalMode.value  = 'edit'
  editingTaskId.value  = task.id
  taskForm.name        = task.name
  taskForm.description = task.description
  taskForm.priority    = task.priority
  taskForm.status      = task.status
  taskForm.due_date    = task.due_date ?? ''
  taskForm.subtasks    = Array.isArray(task.subtasks) ? task.subtasks.join('\n') : ''
  modalError.value     = ''
  showTaskModal.value  = true
  nextTick(() => taskNameInput.value?.focus())
}

const closeTaskModal = () => { showTaskModal.value = false }

const parseSubtasksFromForm = () =>
  taskForm.subtasks
    .split('\n')
    .map(s => s.trim())
    .filter(s => s !== '')

const saveTask = async () => {
  if (!taskForm.name.trim()) { modalError.value = 'Task name is required.'; return }
  saving.value     = true
  modalError.value = ''
  try {
    let res
    if (taskModalMode.value === 'edit') {
      res = await api.put(`tasks/${editingTaskId.value}`, {
        name:        taskForm.name.trim(),
        description: taskForm.description.trim(),
        priority:    taskForm.priority,
        status:      taskForm.status,
        due_date:    taskForm.due_date,
        subtasks:    parseSubtasksFromForm(),
      })
    } else {
      res = await api.post('tasks', {
        project_id:  activeProjectId.value,
        name:        taskForm.name.trim(),
        description: taskForm.description.trim(),
        priority:    taskForm.priority,
        due_date:    taskForm.due_date,
        subtasks:    parseSubtasksFromForm(),
      })
    }
    if (res.success) {
      const updated = res.data
      if (taskModalMode.value === 'edit') {
        const idx = tasks.value.findIndex(t => t.id === updated.id)
        if (idx !== -1) tasks.value[idx] = updated
        if (detailTask.value?.id === updated.id) detailTask.value = updated
      } else {
        tasks.value.unshift(updated)
        const proj = projects.value.find(p => p.id === activeProjectId.value)
        if (proj) proj.tasks_count = (proj.tasks_count ?? 0) + 1
      }
      closeTaskModal()
      showToast(taskModalMode.value === 'edit' ? 'Task updated.' : 'Task created.')
    } else {
      modalError.value = res.message || 'Could not save task.'
    }
  } finally {
    saving.value = false
  }
}

const toggleDone = async (task) => {
  const newStatus = task.status === 'Done' ? 'Todo' : 'Done'
  try {
    const res = await api.put(`tasks/${task.id}`, { status: newStatus })
    if (res.success) {
      const updated = res.data
      const idx     = tasks.value.findIndex(t => t.id === updated.id)
      if (idx !== -1) tasks.value[idx] = updated
      if (detailTask.value?.id === updated.id) detailTask.value = updated
    }
  } catch {
    showToast('Could not update task.', 'error')
  }
}

const deleteTask = async (task) => {
  if (!confirm(`Delete task "${task.name}"?`)) return
  try {
    const res = await api.del(`tasks/${task.id}`)
    if (res.success) {
      tasks.value = tasks.value.filter(t => t.id !== task.id)
      if (detailTask.value?.id === task.id) {
        detailTask.value   = null
        taskComments.value = []
      }
      const proj = projects.value.find(p => p.id === activeProjectId.value)
      if (proj && proj.tasks_count > 0) proj.tasks_count -= 1
      showToast('Task deleted.')
    } else {
      showToast(res.message || 'Could not delete task.', 'error')
    }
  } catch {
    showToast('Could not delete task.', 'error')
  }
}

// ── Detail panel ──────────────────────────────────────────────────────────────

const openDetail = async (task) => {
  detailTask.value   = task
  newComment.value   = ''
  await loadComments(task.id)
  nextTick(() => {
    if (detailContentRef.value) {
      detailContentRef.value.scrollTop = detailContentRef.value.scrollHeight
    }
  })
}

const closeDetail = () => {
  detailTask.value   = null
  taskComments.value = []
  newComment.value   = ''
}

// ── Comment actions ───────────────────────────────────────────────────────────

const postComment = async () => {
  if (!newComment.value.trim() || !detailTask.value || postingComment.value) return
  postingComment.value = true
  try {
    const res = await api.post(`tasks/${detailTask.value.id}/comments`, {
      content: newComment.value.trim(),
    })
    if (res.success) {
      taskComments.value.push(res.data)
      newComment.value = ''
      // Update comment count on task row
      const task = tasks.value.find(t => t.id === detailTask.value.id)
      if (task) task.comments_count = (task.comments_count ?? 0) + 1
      nextTick(() => {
        if (detailContentRef.value) {
          detailContentRef.value.scrollTop = detailContentRef.value.scrollHeight
        }
      })
    } else {
      showToast(res.message || 'Could not post comment.', 'error')
    }
  } catch {
    showToast('Could not post comment.', 'error')
  } finally {
    postingComment.value = false
  }
}

const handleAttach = () => {
  showToast('File attachments are not supported yet.', 'error')
}

// ── Filters ───────────────────────────────────────────────────────────────────

const clearFilters = () => {
  searchQuery.value  = ''
  filterStatus.value = ''
  filterDate.value   = ''
}

// ── Init ──────────────────────────────────────────────────────────────────────

onMounted(loadProjects)
</script>

<style scoped>
/* ── Root ─────────────────────────────────────────────────── */
.tl-root {
  height: 100%;
  overflow: hidden;
  display: flex;
  flex-direction: column;
}

/* ── Layout ───────────────────────────────────────────────── */
.tl-layout {
  display: flex;
  height: 100%;
  width: 100%;
  overflow: hidden;
  align-items: stretch;
}

/* ── Left sidebar ─────────────────────────────────────────── */
.tl-sidebar {
  width: 220px;
  flex-shrink: 0;
  border-right: 1px solid var(--border);
  display: flex;
  flex-direction: column;
  overflow: hidden;
  background: var(--bg-secondary);
}

.tl-sidebar-header {
  padding: 14px 14px 8px;
  flex-shrink: 0;
}

.tl-projects-label {
  font-size: 11px;
  font-weight: 600;
  color: var(--text-tertiary);
  text-transform: uppercase;
  letter-spacing: .8px;
  margin-bottom: 8px;
}

.tl-new-proj-btn {
  width: 100%;
  font-size: 12px;
  padding: 7px;
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 5px;
  background: var(--accent);
  color: #fff;
  border: none;
  border-radius: var(--radius);
  cursor: pointer;
  font-family: var(--font);
  font-weight: 500;
  transition: background .15s;
}
.tl-new-proj-btn:hover { background: var(--accent-hover); }

.tl-project-list {
  flex: 1;
  overflow-y: auto;
  padding: 4px 8px 8px;
}

.tl-proj-skeleton { display: flex; flex-direction: column; gap: 4px; }
.tl-proj-skel-item { height: 32px; background: var(--bg-tertiary); border-radius: var(--radius); animation: tl-shimmer 1.2s ease-in-out infinite; }

.tl-proj-empty {
  font-size: 12px;
  color: var(--text-tertiary);
  padding: 8px 4px;
}

.tl-project-item {
  padding: 8px 10px;
  border-radius: var(--radius);
  cursor: pointer;
  margin-bottom: 2px;
  display: flex;
  align-items: center;
  gap: 8px;
  font-size: 12px;
  font-weight: 400;
  color: var(--text-secondary);
  transition: background .1s;
}
.tl-project-active {
  font-weight: 600;
  color: var(--text-primary);
  background: var(--bg-primary);
}

.tl-proj-dot {
  width: 8px;
  height: 8px;
  border-radius: 50%;
  flex-shrink: 0;
}

.tl-proj-name {
  flex: 1;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.tl-proj-count {
  font-size: 10px;
  color: var(--text-tertiary);
  margin-right: 4px;
}

.tl-proj-del-btn {
  background: none;
  border: none;
  cursor: pointer;
  padding: 1px 4px;
  border-radius: 4px;
  font-size: 11px;
  color: var(--danger);
  line-height: 1;
}

/* ── Middle: task area ────────────────────────────────────── */
.tl-main {
  flex: 1;
  min-width: 0;
  display: flex;
  flex-direction: column;
  overflow: hidden;
}

.tl-toolbar {
  padding: 10px 16px;
  border-bottom: 1px solid var(--border);
  display: flex;
  align-items: center;
  gap: 8px;
  flex-shrink: 0;
  flex-wrap: wrap;
}

.tl-proj-title {
  font-size: 14px;
  font-weight: 600;
  color: var(--text-primary);
  margin-right: 4px;
}

.tl-search-wrap { position: relative; }
.tl-search-icon { position: absolute; left: 8px; top: 50%; transform: translateY(-50%); pointer-events: none; }
.tl-search-input {
  padding: 6px 10px 6px 28px;
  border: 1px solid var(--border);
  border-radius: var(--radius);
  font-size: 12px;
  font-family: var(--font);
  color: var(--text-primary);
  background: var(--bg-primary);
  outline: none;
  width: 180px;
  transition: border-color .15s;
}
.tl-search-input:focus { border-color: var(--accent); }

.tl-filter-select,
.tl-filter-date {
  padding: 6px 10px;
  border: 1px solid var(--border);
  border-radius: var(--radius);
  font-size: 12px;
  font-family: var(--font);
  background: var(--bg-primary);
  color: var(--text-primary);
  outline: none;
}

.tl-task-area {
  flex: 1;
  overflow-y: auto;
  padding: 12px 16px;
}

/* ── Task groups ──────────────────────────────────────────── */
.tl-group {
  margin-bottom: 18px;
}

.tl-group-header {
  display: flex;
  align-items: center;
  gap: 8px;
  margin-bottom: 6px;
  padding-bottom: 6px;
  border-bottom: 2px solid var(--border);
}

.tl-group-label {
  font-size: 11px;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: .6px;
  color: var(--text-tertiary);
}

.tl-group-count {
  font-size: 11px;
  color: var(--text-tertiary);
  background: var(--bg-secondary);
  padding: 1px 7px;
  border-radius: 10px;
}

.tl-group-empty {
  font-size: 12px;
  color: var(--text-tertiary);
  padding: 6px 0;
}

/* ── Task row ─────────────────────────────────────────────── */
.tl-task-row {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 9px 12px;
  border-radius: var(--radius);
  border: 1px solid var(--border);
  margin-bottom: 4px;
  background: var(--bg-primary);
  cursor: pointer;
  transition: box-shadow .15s;
}

.tl-checkbox {
  width: 16px;
  height: 16px;
  border-radius: 50%;
  border: 2px solid var(--border);
  background: transparent;
  flex-shrink: 0;
  display: flex;
  align-items: center;
  justify-content: center;
  cursor: pointer;
  transition: border-color .15s, background .15s;
}
.tl-checkbox:hover { border-color: var(--success); }
.tl-checkbox-done {
  background: var(--success);
  border-color: var(--success);
}

.tl-task-info {
  flex: 1;
  min-width: 0;
}

.tl-task-name {
  font-size: 13px;
  font-weight: 500;
  color: var(--text-primary);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}
.tl-task-name-done {
  color: var(--text-tertiary);
  text-decoration: line-through;
}

.tl-task-desc {
  font-size: 11px;
  color: var(--text-tertiary);
  margin-top: 1px;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.tl-priority-badge {
  font-size: 10px;
  font-weight: 600;
  padding: 2px 7px;
  border-radius: 10px;
  flex-shrink: 0;
}

.tl-due-date {
  font-size: 11px;
  color: var(--text-tertiary);
  flex-shrink: 0;
}
.tl-due-overdue { color: var(--danger); }

.tl-comment-count {
  font-size: 11px;
  color: var(--text-tertiary);
  flex-shrink: 0;
}

.tl-task-action-btn {
  border: none;
  background: none;
  cursor: pointer;
  color: var(--text-tertiary);
  font-size: 12px;
  padding: 2px 4px;
  border-radius: 3px;
  transition: color .1s;
}
.tl-task-action-btn:hover { color: var(--accent); }
.tl-task-del-btn:hover    { color: var(--danger); }

/* ── Empty / loading states ───────────────────────────────── */
.tl-empty-state {
  text-align: center;
  padding: 50px 20px;
}
.tl-empty-icon  { font-size: 32px; margin-bottom: 10px; }
.tl-empty-title { font-size: 14px; font-weight: 500; color: var(--text-primary); margin-bottom: 4px; }
.tl-empty-sub   { font-size: 12px; color: var(--text-tertiary); margin-bottom: 14px; }

.tl-tasks-skeleton { display: flex; flex-direction: column; gap: 4px; }
.tl-task-skel {
  height: 48px;
  background: var(--bg-secondary);
  border-radius: var(--radius);
  animation: tl-shimmer 1.2s ease-in-out infinite;
}

@keyframes tl-shimmer {
  0%   { opacity: 1; }
  50%  { opacity: .4; }
  100% { opacity: 1; }
}

/* ── Right: detail panel ──────────────────────────────────── */
.tl-detail-panel {
  flex-shrink: 0;
  border-left: 1px solid var(--border);
  overflow: hidden;
  transition: width .2s ease;
  display: flex;
  flex-direction: column;
  height: 100%;
  max-height: 100%;
}

.tl-detail-header {
  padding: 12px 14px;
  border-bottom: 1px solid var(--border);
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-shrink: 0;
}

.tl-detail-header-title {
  font-size: 12px;
  font-weight: 600;
  color: var(--text-primary);
}

.tl-detail-close {
  border: none;
  background: none;
  cursor: pointer;
  color: var(--text-tertiary);
  font-size: 16px;
  line-height: 1;
  padding: 2px;
}
.tl-detail-close:hover { color: var(--text-primary); }

/* scrollable content area — the key trick for pinned footer */
.tl-detail-content {
  flex: 1;
  height: 0;
  min-height: 0;
  overflow-y: auto;
  padding: 14px;
  font-size: 12px;
}

.tl-detail-name {
  font-size: 13px;
  font-weight: 600;
  color: var(--text-primary);
  margin-bottom: 10px;
  line-height: 1.4;
  word-break: break-word;
}

.tl-detail-badges {
  display: flex;
  gap: 6px;
  flex-wrap: wrap;
  margin-bottom: 12px;
}

.tl-status-badge,
.tl-badge-sm {
  font-size: 11px;
  padding: 3px 9px;
  border-radius: 10px;
}

.tl-due-badge {
  font-size: 11px;
  padding: 3px 9px;
  border-radius: 10px;
  background: var(--bg-secondary);
  color: var(--text-tertiary);
}

.tl-detail-desc {
  font-size: 12px;
  color: var(--text-secondary);
  margin-bottom: 12px;
  line-height: 1.6;
}

/* ── Subtasks ─────────────────────────────────────────────── */
.tl-section-label {
  font-size: 11px;
  font-weight: 600;
  color: var(--text-tertiary);
  text-transform: uppercase;
  letter-spacing: .5px;
  margin-bottom: 6px;
}

.tl-subtask-row {
  display: flex;
  align-items: center;
  gap: 6px;
  padding: 4px 0;
}

.tl-subtask-dot {
  width: 12px;
  height: 12px;
  border-radius: 50%;
  border: 1.5px solid var(--border);
  flex-shrink: 0;
}

.tl-subtask-text {
  font-size: 12px;
  color: var(--text-secondary);
}

.tl-subtask-spacer { margin-bottom: 12px; }

/* ── Comments ─────────────────────────────────────────────── */
.tl-comments-loading,
.tl-comments-empty {
  font-size: 12px;
  color: var(--text-tertiary);
  padding: 6px 0 10px;
}

.tl-comment {
  background: var(--bg-secondary);
  border-radius: var(--radius);
  padding: 8px 10px;
  margin-bottom: 6px;
}

.tl-comment-header {
  display: flex;
  align-items: center;
  gap: 6px;
  margin-bottom: 3px;
}

.tl-comment-avatar {
  width: 20px;
  height: 20px;
  border-radius: 50%;
  background: var(--accent);
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 9px;
  font-weight: 700;
  color: #fff;
  flex-shrink: 0;
}

.tl-comment-author {
  font-size: 11px;
  font-weight: 600;
  color: var(--text-primary);
}

.tl-comment-date {
  font-size: 10px;
  color: var(--text-tertiary);
  margin-left: auto;
}

.tl-comment-text {
  font-size: 12px;
  color: var(--text-secondary);
  line-height: 1.5;
}

/* ── Fixed comment footer ─────────────────────────────────── */
.tl-comment-footer {
  flex-shrink: 0;
  border-top: 1px solid var(--border);
  padding: 10px 14px;
  background: var(--bg-primary);
}

.tl-comment-box {
  border: 1px solid var(--border);
  border-radius: var(--radius-lg, 8px);
  overflow: hidden;
  background: var(--bg-primary);
  transition: border-color .15s;
}
.tl-comment-box-focused { border-color: var(--accent); }

.tl-comment-textarea {
  width: 100%;
  padding: 10px 12px;
  border: none;
  font-size: 12px;
  font-family: var(--font);
  color: var(--text-primary);
  background: transparent;
  outline: none;
  resize: none;
  min-height: 72px;
  max-height: 120px;
  overflow-y: auto;
  line-height: 1.55;
  display: block;
  box-sizing: border-box;
}

.tl-comment-actions {
  display: flex;
  align-items: center;
  gap: 6px;
  padding: 7px 10px;
  border-top: 1px solid var(--border-light);
  background: var(--bg-secondary);
}

.tl-attach-label {
  display: flex;
  align-items: center;
  gap: 4px;
  padding: 4px 8px;
  border-radius: var(--radius);
  cursor: pointer;
  font-size: 11px;
  color: var(--text-secondary);
  border: 1px solid var(--border);
  background: var(--bg-primary);
  transition: background .12s, color .12s, border-color .12s;
  font-family: var(--font);
  user-select: none;
}
.tl-attach-label:hover {
  background: var(--accent-light);
  color: var(--accent);
  border-color: var(--accent);
}

.tl-post-btn { margin-left: auto; }

/* ── Buttons ──────────────────────────────────────────────── */
.tl-btn-primary {
  background: var(--accent);
  color: #fff;
  border: none;
  border-radius: var(--radius);
  cursor: pointer;
  font-family: var(--font);
  font-weight: 500;
  transition: background .15s;
}
.tl-btn-primary:hover:not(:disabled) { background: var(--accent-hover); }
.tl-btn-primary:disabled { opacity: .5; cursor: not-allowed; }

.tl-btn-secondary {
  background: var(--bg-tertiary);
  color: var(--text-secondary);
  border: none;
  border-radius: var(--radius);
  cursor: pointer;
  font-family: var(--font);
  font-weight: 500;
  transition: background .15s;
}
.tl-btn-secondary:hover { background: var(--border); }

.tl-btn-sm { padding: 5px 12px; font-size: 12px; }

.tl-add-task-btn {
  margin-left: auto;
  display: flex;
  align-items: center;
  gap: 5px;
}

/* ── Modals ───────────────────────────────────────────────── */
.tl-modal-backdrop {
  position: fixed;
  inset: 0;
  background: rgba(0,0,0,.35);
  z-index: 9000;
  display: flex;
  align-items: center;
  justify-content: center;
}

.tl-modal {
  background: var(--bg-primary);
  border-radius: var(--radius-lg, 8px);
  padding: 22px 24px;
  box-shadow: 0 8px 32px rgba(0,0,0,.12);
  display: flex;
  flex-direction: column;
  gap: 0;
}

.tl-modal-title {
  font-size: 14px;
  font-weight: 600;
  color: var(--text-primary);
  margin-bottom: 14px;
}

.tl-form-input,
.tl-form-select {
  width: 100%;
  padding: 8px 12px;
  border: 1px solid var(--border);
  border-radius: var(--radius);
  font-size: 13px;
  font-family: var(--font);
  color: var(--text-primary);
  background: var(--bg-primary);
  outline: none;
  margin-bottom: 10px;
  box-sizing: border-box;
  transition: border-color .15s;
}
.tl-form-input:focus,
.tl-form-select:focus { border-color: var(--accent); }

.tl-form-textarea {
  width: 100%;
  padding: 8px 12px;
  border: 1px solid var(--border);
  border-radius: var(--radius);
  font-size: 13px;
  font-family: var(--font);
  color: var(--text-primary);
  background: var(--bg-primary);
  outline: none;
  resize: none;
  margin-bottom: 10px;
  box-sizing: border-box;
  transition: border-color .15s;
}
.tl-form-textarea:focus { border-color: var(--accent); }

.tl-form-label {
  font-size: 11px;
  color: var(--text-tertiary);
  display: block;
  margin-bottom: 4px;
}

.tl-task-form-grid {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 10px;
  margin-bottom: 0;
}

.tl-modal-error {
  font-size: 12px;
  color: var(--danger);
  margin-bottom: 8px;
}

.tl-modal-footer {
  display: flex;
  gap: 8px;
  justify-content: flex-end;
  margin-top: 4px;
}

/* ── Toast ────────────────────────────────────────────────── */
.tl-toast {
  position: fixed;
  top: 16px;
  right: 20px;
  padding: 10px 16px;
  border-radius: var(--radius);
  font-size: 13px;
  font-weight: 500;
  z-index: 9999;
  box-shadow: 0 4px 12px rgba(0,0,0,.15);
}
.tl-toast-success { background: var(--success); color: #fff; }
.tl-toast-error   { background: var(--danger);  color: #fff; }

.tl-toast-fade-enter-active,
.tl-toast-fade-leave-active { transition: opacity .25s, transform .25s; }
.tl-toast-fade-enter-from,
.tl-toast-fade-leave-to { opacity: 0; transform: translateY(-8px); }
</style>
