const routes = [];

export function defineRoutes(list) { routes.length = 0; routes.push(...list); }

export function currentPath() {
  const raw = location.hash.slice(1) || '/dashboard';
  return raw.split('?')[0] || '/dashboard';
}

export function navigate(path, { replace = false } = {}) {
  const target = '#' + (path.startsWith('/') ? path : `/${path}`);
  if (replace) location.replace(target);
  else location.hash = target;
}

function parseHash() {
  const raw = location.hash.slice(1) || '/dashboard';
  const [pathPart = '', queryPart = ''] = raw.split('?');
  const query = {};
  if (queryPart) new URLSearchParams(queryPart).forEach((value, key) => { query[key] = value; });
  return { path: pathPart || '/dashboard', query };
}

function match(pattern, path) {
  const p = pattern.split('/').filter(Boolean);
  const s = path.split('/').filter(Boolean);
  if (p.length !== s.length) return null;
  const params = {};
  for (let i = 0; i < p.length; i += 1) {
    if (p[i].startsWith(':')) params[p[i].slice(1)] = decodeURIComponent(s[i]);
    else if (p[i] !== s[i]) return null;
  }
  return params;
}

export function startRouter(onResolve) {
  const resolve = async () => {
    const { path, query } = parseHash();
    let found = null;
    let params = {};
    for (const route of routes) {
      const matched = match(route.path, path);
      if (matched) { found = route; params = matched; break; }
    }
    await onResolve({ path, query, params, route: found });
  };
  window.addEventListener('hashchange', resolve);
  return resolve();
}
