/** @type {import('tailwindcss').Config} */
export default {
  content: [
    './resources/js/**/*.{js,vue}',
  ],

  theme: {
    extend: {
      colors: {
        // BuddyBoss CSS custom properties — match HTML prototype exactly
        accent:          'var(--accent, #E07B39)',
        'accent-hover':  'var(--accent-hover, #C96B2A)',
        'accent-light':  'var(--accent-light, #FDF4EE)',
        'bg-primary':    'var(--bg-primary, #ffffff)',
        'bg-secondary':  'var(--bg-secondary, #FAF6F2)',
        'bg-tertiary':   'var(--bg-tertiary, #F2EBE3)',
        'text-primary':  'var(--text-primary, #1A1A1A)',
        'text-secondary':'var(--text-secondary, #5C5249)',
        'text-tertiary': 'var(--text-tertiary, #9C8878)',
        border:          'var(--border, #E8DDD4)',
        'border-light':  'var(--border-light, #F2EBE3)',
        success:         'var(--success, #1a8a56)',
        warning:         'var(--warning, #b86e0a)',
        danger:          'var(--danger, #d42b2b)',
        purple:          'var(--purple, #8B5CF6)',
      },

      fontFamily: {
        sans: ['Inter', 'ui-sans-serif', 'system-ui', 'sans-serif'],
        mono: ['JetBrains Mono', 'ui-monospace', 'monospace'],
      },
    },
  },

  plugins: [],
};
