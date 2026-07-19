import { createRouter, createWebHashHistory } from 'vue-router'

// Light views — loaded eagerly (fast nav for common pages)
import DashboardView        from '@/views/DashboardView.vue'
import TicketsView          from '@/views/TicketsView.vue'
import SystemPromptsView    from '@/views/SystemPromptsView.vue'
import SettingsView         from '@/views/SettingsView.vue'

// Heavy views — lazy-loaded on first visit
const TicketDetailView     = () => import('@/views/TicketDetailView.vue')
const TicketLogView        = () => import('@/views/TicketLogView.vue')
const TicketLogDetailView  = () => import('@/views/TicketLogDetailView.vue')
const QaReviewView         = () => import('@/views/QaReviewView.vue')
const ProdView             = () => import('@/views/ProdView.vue')
const JiraEscalationsView  = () => import('@/views/JiraEscalationsView.vue')
const StudyTicketsView     = () => import('@/views/StudyTicketsView.vue')
const StudyTicketDetailView = () => import('@/views/StudyTicketDetailView.vue')
const TaskListView         = () => import('@/views/TaskListView.vue')
const KnowledgeBaseView    = () => import('@/views/KnowledgeBaseView.vue')
const ScorecardView        = () => import('@/views/ScorecardView.vue')
const RocksView            = () => import('@/views/RocksView.vue')
const ApiCostsView         = () => import('@/views/ApiCostsView.vue')

const routes = [
  { path: '/',                    redirect: '/dashboard' },
  {
    path: '/dashboard',
    component: DashboardView,
    meta: { title: 'Dashboard', breadcrumb: 'TicketWise AI / Dashboard' },
  },
  {
    path: '/tickets',
    component: TicketsView,
    meta: { title: 'Ticket analysis', breadcrumb: 'TicketWise AI / Ticket analysis' },
  },
  {
    path: '/tickets/:id',
    component: TicketDetailView,
    meta: { title: 'Ticket detail', breadcrumb: 'TicketWise AI / Ticket analysis / Detail', fullScreen: true },
  },
  {
    path: '/ticket-log',
    component: TicketLogView,
    meta: { title: 'Ticket log', breadcrumb: 'TicketWise AI / Ticket log' },
  },
  {
    path: '/ticket-log/:id',
    component: TicketLogDetailView,
    meta: { title: 'Ticket log detail', breadcrumb: 'TicketWise AI / Ticket log / Detail', fullScreen: true },
  },
  {
    path: '/qa-review',
    component: QaReviewView,
    meta: { title: 'QA review', breadcrumb: 'TicketWise AI / QA review' },
  },
  {
    path: '/prod',
    component: ProdView,
    meta: { title: 'PROD', breadcrumb: 'TicketWise AI / PROD', fullScreen: true },
  },
  {
    path: '/jira-escalations',
    component: JiraEscalationsView,
    meta: { title: 'Jira escalations', breadcrumb: 'TicketWise AI / Jira escalations' },
  },
  {
    path: '/study-tickets',
    component: StudyTicketsView,
    meta: { title: 'Study tickets', breadcrumb: 'TicketWise AI / Study tickets' },
  },
  {
    path: '/study-tickets/:id',
    component: StudyTicketDetailView,
    meta: { title: 'Study ticket detail', breadcrumb: 'TicketWise AI / Study tickets / Detail', fullScreen: true, hideTopbar: true },
  },
  {
    path: '/task-list',
    component: TaskListView,
    meta: { title: 'Task list', breadcrumb: 'TicketWise AI / Task list', fullScreen: true },
  },
  {
    path: '/system-prompts',
    component: SystemPromptsView,
    meta: { title: 'System prompts', breadcrumb: 'TicketWise AI / System prompts' },
  },
  {
    path: '/knowledge-base',
    component: KnowledgeBaseView,
    meta: { title: 'Knowledge base', breadcrumb: 'TicketWise AI / Knowledge base' },
  },
  {
    path: '/scorecard',
    component: ScorecardView,
    meta: { title: 'Scorecard', breadcrumb: 'TicketWise AI / Scorecard' },
  },
  {
    path: '/rocks',
    component: RocksView,
    meta: { title: 'Rocks tracker', breadcrumb: 'TicketWise AI / Rocks tracker' },
  },
  {
    path: '/api-costs',
    component: ApiCostsView,
    meta: { title: 'API costs', breadcrumb: 'TicketWise AI / API costs' },
  },
  {
    path: '/settings',
    component: SettingsView,
    meta: { title: 'Settings', breadcrumb: 'TicketWise AI / Settings' },
  },
]

export default createRouter({
  history: createWebHashHistory(),
  routes,
})
