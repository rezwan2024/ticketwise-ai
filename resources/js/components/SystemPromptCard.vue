<template>
  <!--
    System prompt card — matches .agent-card from HTML prototype exactly.
    - Normal card:  border var(--border-light), white bg, hover border turns accent
    - QA prompt:    border var(--purple), purple-bg, name + stats purple (is_qa_prompt=1)
    - PROD analyst: border #d85a30, #fff4ee bg, name + stats #d85a30 (slug=prod-bug-analyst)
    - Default badge shown when is_default=true on normal cards
    - Icon bg cycles through 3 color themes by (id-1)%3 for regular prompts
  -->
  <div
    :class="[
      'rounded-xl p-5 border transition-[border-color] duration-150 cursor-pointer',
      isQa   ? 'border-[var(--purple)] bg-[var(--purple-bg)]' :
      isProd ? 'border-[#d85a30] bg-[#fff4ee]' :
               'border-[var(--border-light)] bg-bg-primary hover:border-[var(--accent)]',
    ]"
    :style="{ boxShadow: 'var(--shadow-sm)' }"
    @click="$emit('select', prompt)"
  >

    <!-- ── Header: icon + name + badge ───────────────────────────────── -->
    <div class="flex items-center gap-3 mb-[14px]">

      <!-- Icon box: 40×40, radius 10px, font-size 18px -->
      <div
        :style="iconStyle"
        class="w-10 h-10 rounded-[10px] flex items-center justify-center text-[18px] flex-shrink-0 select-none"
      >{{ prompt.icon || '🤖' }}</div>

      <div class="min-w-0">
        <!-- Prompt name: 14px / 600 -->
        <div
          class="text-[14px] font-semibold leading-snug truncate"
          :style="{ color: nameColor }"
        >{{ prompt.name }}</div>

        <!-- Badge row (Default / Auto-runs / On-demand) -->
        <span
          v-if="badge"
          class="inline-flex items-center text-[10px] font-medium px-[10px] py-[3px] rounded-full mt-[3px]"
          :style="badgeStyle"
        >{{ badge.label }}</span>
      </div>
    </div>

    <!-- ── Description: 12px / text-secondary / line-height 1.5 ─────── -->
    <div
      class="text-[12px] leading-[1.5] mb-[14px]"
      :style="{ color: descColor }"
    >{{ prompt.description }}</div>

    <!-- ── Stats: gap 16px, border-top, padding-top 12px ─────────────── -->
    <!-- gap-4 = 16px, pt-3 = 12px -->
    <div class="flex gap-4 pt-3 border-t border-[var(--border-light)]">
      <div>
        <div class="text-[10px] text-text-tertiary">{{ statLabels[0] }}</div>
        <div class="text-[13px] font-semibold" :style="{ color: statColor }">
          {{ prompt.analyses_count ?? 0 }}
        </div>
      </div>
      <div>
        <div class="text-[10px] text-text-tertiary">{{ statLabels[1] }}</div>
        <div class="text-[13px] font-semibold" :style="{ color: helpfulnessColor }">
          {{ prompt.helpfulness_score ?? 0 }}%
        </div>
      </div>
    </div>

    <!-- ── Actions: gap 6px, margin-top 12px, padding-top 10px ──────── -->
    <div class="flex gap-[6px] mt-3 pt-[10px] border-t border-[var(--border-light)]">

      <!-- Edit button — .btn.btn-secondary.btn-sm pattern -->
      <button
        @click.stop="$emit('edit', prompt)"
        class="flex-1 inline-flex justify-center items-center gap-[5px] rounded-lg border border-border bg-bg-primary text-text-primary hover:bg-bg-secondary transition-colors"
        style="font-size:11px;padding:4px 10px;font-family:var(--font);"
      >✏️ Edit</button>

      <!-- Delete button — danger styling from prototype exactly -->
      <button
        @click.stop="$emit('delete', prompt)"
        class="flex-1 inline-flex justify-center items-center gap-[5px] rounded-lg border transition-colors"
        style="font-size:11px;padding:4px 10px;font-family:var(--font);background:var(--danger-bg);color:var(--danger);border-color:var(--danger);"
      >🗑 Delete</button>

    </div>
  </div>
</template>

<script setup>
import { computed } from 'vue'

const props = defineProps({
  prompt: { type: Object, required: true },
})

defineEmits(['edit', 'delete', 'select'])

// ── System prompt type detection ──────────────────────────────────────────────

const isQa   = computed(() => !!props.prompt.is_qa_prompt)
const isProd = computed(() => props.prompt.slug === 'prod-bug-analyst')

// ── Icon background/color ─────────────────────────────────────────────────────
// QA + PROD have fixed colors; normal prompts cycle through 3 themes by (id-1)%3
// Theme order matches the seeded prompts: id1=accent(orange), id2=purple, id3=green

const ICON_THEMES = [
  { background: 'var(--accent-light)',  color: 'var(--accent)'        },
  { background: 'var(--purple-bg)',     color: 'var(--purple)'        },
  { background: 'var(--success-bg)',    color: 'var(--success-text)'  },
]

const iconStyle = computed(() => {
  if (isQa.value)   return { background: 'var(--purple-bg)', color: 'var(--purple)' }
  if (isProd.value) return { background: '#fff4ee',          color: '#d85a30'       }
  const idx = Math.max(0, (props.prompt.id - 1)) % ICON_THEMES.length
  return ICON_THEMES[idx]
})

// ── Name color ────────────────────────────────────────────────────────────────

const nameColor = computed(() => {
  if (isQa.value)   return 'var(--purple)'
  if (isProd.value) return '#d85a30'
  return 'var(--text-primary)'
})

// ── Badge ─────────────────────────────────────────────────────────────────────
// Returns { label } or null

const badge = computed(() => {
  if (isQa.value)              return { label: 'Auto-runs' }
  if (isProd.value)            return { label: 'On-demand' }
  if (props.prompt.is_default) return { label: 'Default'   }
  return null
})

// badge inline style — matches prototype exactly
const badgeStyle = computed(() => {
  if (isQa.value) return {
    background: 'var(--purple-bg)',
    color:      'var(--purple)',
    border:     '1px solid var(--purple)',
  }
  if (isProd.value) return {
    background: '#fff4ee',
    color:      '#d85a30',
    border:     '1px solid #d85a30',
  }
  // Default badge: .badge-success
  return {
    background: 'var(--success-bg)',
    color:      'var(--success-text)',
    fontWeight: '600',
  }
})

// ── Description color ─────────────────────────────────────────────────────────

const descColor = computed(() => {
  if (isQa.value)   return 'var(--purple-text)'
  if (isProd.value) return '#7a3010'
  return 'var(--text-secondary)'
})

// ── Stat labels — QA and PROD have custom labels ──────────────────────────────

const statLabels = computed(() => {
  if (isQa.value)   return ['Reviews',  'Avg score'  ]
  if (isProd.value) return ['Reports',  'Jira hits'  ]
  return                   ['Analyses', 'Helpfulness']
})

// ── Stat colors ───────────────────────────────────────────────────────────────

// First stat (analyses/reviews/reports) — themed or neutral
const statColor = computed(() => {
  if (isQa.value)   return 'var(--purple)'
  if (isProd.value) return '#d85a30'
  return 'var(--text-primary)'
})

// Second stat (helpfulness/avg score/jira hits) — for normal prompts: green ≥75%, warning <75%
const helpfulnessColor = computed(() => {
  if (isQa.value)   return 'var(--purple)'
  if (isProd.value) return '#d85a30'
  const score = props.prompt.helpfulness_score ?? 0
  return score >= 75 ? 'var(--success)' : 'var(--warning)'
})
</script>
