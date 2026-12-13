export const API_BASE = '/index.php?path=/api/v1';

export class ApiError extends Error {
  constructor(code, message, status = 0, fields = {}) {
    super(message || '请求失败');
    this.name = 'ApiError';
    this.code = code || 'UNKNOWN_ERROR';
    this.status = status;
    this.fields = fields || {};
  }
}

let csrfToken = '';
let mockAdapter = null;

export function setMockAdapter(adapter) { mockAdapter = adapter; }
export function getCsrfToken() { return csrfToken; }
export function setCsrfToken(token) { csrfToken = token || ''; }

function signalUnauthorized() {
  window.dispatchEvent(new CustomEvent('auth:unauthorized'));
}

export async function fetchCsrf() {
  let res;
  try {
    res = await fetch(`${API_BASE}/csrf`, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
  } catch {
    throw new ApiError('NETWORK_ERROR', '无法连接后端服务，请先启动 PHP 开发服务器。', 0);
  }
  let json;
  try { json = await res.json(); } catch { throw new ApiError('INVALID_RESPONSE', 'CSRF 接口响应格式错误。', res.status); }
  if (!res.ok || !json.data?.csrfToken) {
    throw new ApiError(json.error?.code || 'CSRF_FAILED', json.error?.message || '无法获取 CSRF Token。', res.status);
  }
  csrfToken = json.data.csrfToken;
  return csrfToken;
}

export function requestUrl(path) {
  const [route, ...query] = path.split('?');
  const params = new URLSearchParams(query.join('?'));
  params.delete('path');
  params.set('path', `/api/v1${route}`);
  return `/index.php?${params.toString()}`;
}

export async function api(path, { method = 'GET', body, mock = false, signal } = {}) {
  const verb = method.toUpperCase();
  if (mock) {
    if (!mockAdapter) throw new ApiError('MOCK_UNAVAILABLE', '演示数据适配器未加载。', 0);
    return mockAdapter(path, verb, body);
  }

  const headers = { Accept: 'application/json' };
  const isWrite = !['GET', 'HEAD'].includes(verb);
  if (body !== undefined) headers['Content-Type'] = 'application/json';
  if (isWrite) headers['X-CSRF-Token'] = csrfToken;

  let res;
  try {
    res = await fetch(requestUrl(path), {
      method: verb, headers, credentials: 'same-origin',
      body: body !== undefined ? JSON.stringify(body) : undefined, signal
    });
  } catch (error) {
    if (error?.name === 'AbortError') throw error;
    throw new ApiError('NETWORK_ERROR', '无法连接后端服务，请检查服务是否已启动。', 0);
  }

  let json;
  try { json = await res.json(); } catch { throw new ApiError('INVALID_RESPONSE', '服务器响应不是有效 JSON。', res.status); }
  if (!res.ok) {
    const err = json.error || {};
    if (res.status === 401 && path !== '/auth/login') signalUnauthorized();
    throw new ApiError(err.code || 'HTTP_ERROR', err.message || `请求失败（${res.status}）`, res.status, err.fields || {});
  }
  return json;
}

// Aggregate pages instead of treating the first page as the complete dataset.
export async function listAll(path, { maxRows = 10000 } = {}) {
  const [route, ...query] = path.split('?');
  const params = new URLSearchParams(query.join('?'));
  params.set('pageSize','1000');
  const rows = [];
  for (let page=1; page<=100; page++) {
    params.set('page',String(page));
    const result=await api(`${route}?${params}`);
    if (!Array.isArray(result.data)) throw new ApiError('INVALID_RESPONSE','列表接口格式错误。');
    rows.push(...result.data);
    const total = Number(result.meta?.total ?? rows.length);
    if (rows.length > maxRows || total > maxRows) throw new ApiError('TOO_MANY_ROWS','记录过多，请缩小查询范围，避免不完整统计。');
    if (!result.meta || rows.length >= total) return { data:rows,meta:{total:rows.length} };
    if (!result.data.length) throw new ApiError('INVALID_RESPONSE','分页结果不完整，请刷新重试。');
  }
  throw new ApiError('TOO_MANY_ROWS','分页数量超出安全限制。');
}
