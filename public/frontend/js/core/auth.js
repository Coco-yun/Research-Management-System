import { api, fetchCsrf, setCsrfToken } from './api.js?v=20261212ae';

let user = null;
let permissions = [];
let ready = false;
const SESSION_FLAG = 'research-session-active';

export function currentUser() { return user; }
export function isAuthenticated() { return !!user; }
export function isReady() { return ready; }
export function getUserPermissions() { return [...permissions]; }
export function can(permission) { return permissions.includes(permission); }
export function hasRole(...roles) { return !!user && roles.includes(user.role); }

export function clearSession() { user = null; permissions = []; ready = true; localStorage.removeItem(SESSION_FLAG); setCsrfToken(''); }

export async function restoreSession() {
  if (!localStorage.getItem(SESSION_FLAG)) {
    ready = true;
    return null;
  }
  try {
    const json = await api('/me');
    user = json.data?.user || null;
    permissions = json.data?.permissions || [];
    if (!user) { clearSession(); return null; }
    await fetchCsrf();
  } catch (error) {
    if (error.status === 401) {
      clearSession();
      localStorage.removeItem(SESSION_FLAG);
    } else { clearSession(); throw error; }
  }
  ready = true;
  return user;
}

export async function login(username, password) {
  await fetchCsrf();
  const json = await api('/auth/login', { method: 'POST', body: { username, password } });
  user = json.data?.user || null;
  permissions = [];
  if (json.data?.csrfToken) setCsrfToken(json.data.csrfToken);
  localStorage.setItem(SESSION_FLAG, '1');
  ready = true;
  await restoreSession();
  if (!user) throw new Error('登录会话未建立，请重新登录。');
  return user;
}

export async function logout() {
  try { await fetchCsrf(); await api('/auth/logout', { method: 'POST', body: {} }); } catch { /* 本地态仍清理 */ }
  localStorage.removeItem(SESSION_FLAG);
  clearSession();
}
