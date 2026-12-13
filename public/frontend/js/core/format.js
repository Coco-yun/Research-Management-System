export function money(cents) {
  if (cents === null || cents === undefined || cents === '') return '—';
  const value = Number(cents);
  if (!Number.isFinite(value)) return '—';
  const abs = Math.abs(Math.trunc(value));
  const sign = value < 0 ? '-' : '';
  return `${sign}¥${Math.floor(abs / 100).toLocaleString('zh-CN')}.${String(abs % 100).padStart(2, '0')}`;
}

export function dateOnly(value) {
  if (!value) return '—';
  return String(value).slice(0, 10);
}

export function dateTime(value) {
  if (!value) return '—';
  const date = new Date(value);
  if (Number.isNaN(date.getTime())) return String(value);
  return date.toLocaleString('zh-CN', { hour12: false });
}

export function truncate(text, length = 40) {
  if (!text) return '';
  return String(text).length > length ? `${String(text).slice(0, length)}…` : String(text);
}
