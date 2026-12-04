import type { ObjectDirective } from 'vue'

const focusable = 'a[href], button:not(:disabled), input:not(:disabled), select:not(:disabled), textarea:not(:disabled), [tabindex]:not([tabindex="-1"])'
const cleanups = new WeakMap<HTMLElement, () => void>()

/** Keep keyboard focus inside a visible dialog and restore its trigger on close. */
export const focusDialog: ObjectDirective<HTMLElement> = {
  mounted(el, binding) {
    if (binding.value === false) return
    activate(el)
  },
  updated(el, binding) {
    if (binding.value === binding.oldValue) return
    if (binding.value === false) { cleanups.get(el)?.(); cleanups.delete(el) }
    else activate(el)
  },
  beforeUnmount(el) { cleanups.get(el)?.(); cleanups.delete(el) },
}

function activate(el: HTMLElement) {
  const previous = document.activeElement instanceof HTMLElement ? document.activeElement : null
  const previousOverflow = document.body.style.overflow
  document.body.style.overflow = 'hidden'
  const controls = () => Array.from(el.querySelectorAll<HTMLElement>(focusable))
    .filter((item) => item.getClientRects().length && !item.closest('[inert]'))
  el.tabIndex = -1
  const focusFirst = () => (controls()[0] ?? el).focus()
  const keydown = (event: KeyboardEvent) => {
    if (event.key !== 'Tab') return
    const items = controls()
    const first = items[0]
    const last = items.at(-1)
    if (!first || !last) { event.preventDefault(); el.focus(); return }
    if (event.shiftKey && (document.activeElement === first || document.activeElement === el)) {
      event.preventDefault(); last.focus()
    } else if (!event.shiftKey && document.activeElement === last) {
      event.preventDefault(); first.focus()
    }
  }
  const focusin = (event: FocusEvent) => {
    if (event.target instanceof Node && !el.contains(event.target)) focusFirst()
  }
  el.addEventListener('keydown', keydown)
  document.addEventListener('focusin', focusin)
  focusFirst()
  cleanups.set(el, () => {
    el.removeEventListener('keydown', keydown)
    document.removeEventListener('focusin', focusin)
    document.body.style.overflow = previousOverflow
    if (previous?.isConnected) previous.focus()
  })
}
