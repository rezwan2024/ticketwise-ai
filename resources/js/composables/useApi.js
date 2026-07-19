/**
 * Shared API composable — wraps fetch with WP nonce + consistent response shape.
 *
 * All requests go to the ticketwise-ai/v1/ REST namespace.
 * Response envelope: { success: bool, data: any, message: string }
 */
export function useApi() {
  const base  = (window.ticketwiseAI?.restUrl || '').replace(/\/$/, '')
  const nonce = window.ticketwiseAI?.nonce || ''

  async function apiFetch(path, options = {}) {
    const url = `${base}/${path.replace(/^\//, '')}`
    try {
      const res = await fetch(url, {
        ...options,
        headers: {
          'X-WP-Nonce': nonce,
          'Content-Type': 'application/json',
          ...(options.headers || {}),
        },
      })
      return await res.json()
    } catch {
      return { success: false, message: 'Network error. Please check your connection and try again.' }
    }
  }

  return {
    get:   (path)        => apiFetch(path),
    post:  (path, body)  => apiFetch(path, { method: 'POST',   body: JSON.stringify(body ?? {}) }),
    put:   (path, body)  => apiFetch(path, { method: 'PUT',    body: JSON.stringify(body ?? {}) }),
    patch: (path, body)  => apiFetch(path, { method: 'PATCH',  body: JSON.stringify(body ?? {}) }),
    del:   (path)        => apiFetch(path, { method: 'DELETE' }),
  }
}
