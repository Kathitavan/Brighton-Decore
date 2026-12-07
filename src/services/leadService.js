// src/services/leadService.js
// Brighton Decor Ltd — Production API Client (Hostinger PHP REST API)

let cachedCsrfToken = null;

/**
 * Get the configured API base URL.
 * Empty string by default for same-origin requests (/api/...) on Hostinger.
 */
export function getApiBaseUrl() {
  const envUrl = (import.meta.env.VITE_API_BASE_URL || '').trim();
  if (!envUrl) return '';

  // Never allow localhost / loopback URLs to leak into production builds
  if (import.meta.env.PROD && /^https?:\/\/(localhost|127\.0\.0\.1)(:\d+)?(\/|$)/i.test(envUrl)) {
    return '';
  }

  return envUrl.replace(/\/+$/, '');
}

/**
 * Fetch a fresh CSRF token from /api/csrf-token (also sets HttpOnly double-submit cookie).
 */
export async function fetchCsrfToken(forceRefresh = false) {
  if (cachedCsrfToken && !forceRefresh) {
    return cachedCsrfToken;
  }

  const baseUrl = getApiBaseUrl();
  const response = await fetch(`${baseUrl}/api/csrf-token`, {
    method: 'GET',
    credentials: 'same-origin',
    headers: {
      Accept: 'application/json',
    },
  });

  if (!response.ok) {
    throw new Error('Unable to initialize security session. Please refresh the page.');
  }

  const data = await response.json();
  if (!data?.csrfToken) {
    throw new Error('Invalid security token response from server.');
  }

  cachedCsrfToken = data.csrfToken;
  return cachedCsrfToken;
}

async function postWithCsrf(endpointPath, payload, retryOnCsrfFailure = true) {
  const baseUrl = getApiBaseUrl();
  const endpoint = `${baseUrl}${endpointPath}`;
  const csrfToken = await fetchCsrfToken(false);

  const response = await fetch(endpoint, {
    method: 'POST',
    credentials: 'same-origin',
    headers: {
      'Content-Type': 'application/json',
      Accept: 'application/json',
      'X-CSRF-Token': csrfToken,
    },
    body: JSON.stringify({
      ...payload,
      _csrf: csrfToken,
    }),
  });

  let data = null;
  try {
    data = await response.json();
  } catch {
    throw new Error('Unable to reach the server. Please try again or call us directly.');
  }

  // If CSRF token expired between page load and submit, refresh once and retry automatically
  if (response.status === 403 && retryOnCsrfFailure) {
    cachedCsrfToken = null;
    await fetchCsrfToken(true);
    return postWithCsrf(endpointPath, payload, false);
  }

  if (!response.ok || !data?.success) {
    const err = new Error(
      data?.error || 'Submission failed. Please review your details and try again.'
    );
    err.statusCode = response.status;
    err.fieldErrors = data?.errors || null;
    err.referenceId = data?.referenceId || null;
    throw err;
  }

  return data;
}

/**
 * Submit an appointment / free site measurement booking to POST /api/appointments.
 */
export async function submitAppointment(payload) {
  return postWithCsrf('/api/appointments', payload);
}

/**
 * Submit a contact message, quote request, team inquiry, or 3D studio look to POST /api/contact.
 */
export async function submitContact(payload) {
  return postWithCsrf('/api/contact', payload);
}

/**
 * Unified submission helper routing appointment bookings vs enquiries to dedicated REST endpoints.
 */
export async function submitLead(payload) {
  const type = payload?.type || 'general';
  if (type === 'measurement' || type === 'consultation') {
    return submitAppointment(payload);
  }
  return submitContact(payload);
}
