(() => {
  'use strict'

  const root = document.getElementById('ocn-restock-editor')
  if (!root) return
  const form = root.querySelector('#form-module')
  const message = form.querySelector('[data-message]')
  const history = form.querySelector('[data-settings-history]')
  const copies = form.querySelector('[data-settings-backups]')
  const reset = root.querySelector('[data-settings-reset]')
  const unsaved = root.querySelector('[data-unsaved]')
  const fields = form.querySelector('fieldset')
  const snapshot = () => new URLSearchParams(new FormData(form)).toString()
  let saved = snapshot()
  let leaving = false

  form.addEventListener('shown.bs.tab', () => {
    for (const panel of [history, copies]) panel.hidden = !panel.classList.contains('active')
  })
  form.addEventListener('change', () => {
    unsaved.hidden = saved === snapshot()
    message.hidden = true
  })
  form.addEventListener('ocn:settings-reload', () => { leaving = true })
  window.addEventListener('beforeunload', event => {
    if (!leaving && !unsaved.hidden) {
      event.preventDefault()
      event.returnValue = ''
    }
  })
  reset.addEventListener('click', () => {
    if (form.hasAttribute('aria-busy') || !confirm(reset.dataset.confirm)) return
    leaving = true
    location.reload()
  })

  form.addEventListener('submit', async event => {
    event.preventDefault()
    if (form.hasAttribute('aria-busy')) return
    const data = new FormData(form)
    const close = event.submitter?.hasAttribute('data-close')
    message.hidden = true
    form.setAttribute('aria-busy', 'true')
    fields.disabled = true
    try {
      const response = await fetch(form.action, { method: 'POST', body: data })
      const result = await response.json()
      if (response.ok && result.success) {
        saved = new URLSearchParams(data).toString()
        unsaved.hidden = true
        if (close) {
          leaving = true
          return location.assign(root.querySelector('[data-back]').href)
        }
        history.dispatchEvent(new Event('ocn:settings-saved'))
        message.className = 'alert alert-success'
        message.textContent = result.success
      } else {
        message.className = 'alert alert-danger'
        message.textContent = result.error?.warning || form.dataset.failure
      }
    } catch {
      message.className = 'alert alert-danger'
      message.textContent = form.dataset.failure
    } finally {
      fields.disabled = false
      form.removeAttribute('aria-busy')
      if (!leaving) {
        message.hidden = false
        message.scrollIntoView({ block: 'nearest' })
      }
    }
  })
})()
