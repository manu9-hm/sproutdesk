// The API sends local (IST) times as plain strings, so they are formatted as text
// and never pass through the viewer's own time zone.

/** 1250000 -> "₹12,500", 125050 -> "₹1,250.50" */
export const money = (paise) =>
  new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR', minimumFractionDigits: paise % 100 ? 2 : 0 }).format(paise / 100);

/** "1,250.50" -> 125050. Returns null when it is not a valid amount. */
export function toPaise(text) {
  const clean = String(text).replace(/[,\s]/g, '');
  const match = /^(\d{1,8})(?:\.(\d{1,2}))?$/.exec(clean);
  return match ? Number(match[1]) * 100 + Number((match[2] ?? '').padEnd(2, '0')) : null;
}

/** "2026-03-10 17:05:00" -> "5:05 pm" */
export function time(stamp) {
  if (!stamp) return '';
  const [hour, minute] = stamp.slice(11, 16).split(':');
  return `${Number(hour) % 12 || 12}:${minute} ${Number(hour) < 12 ? 'am' : 'pm'}`;
}

export function day(date, options = { weekday: 'short', day: 'numeric', month: 'short' }) {
  return new Intl.DateTimeFormat('en-IN', { ...options, timeZone: 'UTC' }).format(new Date(`${date.slice(0, 10)}T00:00:00Z`));
}

/** True only for real calendar dates: 2026-02-31 does not survive the round trip. */
export function isDate(text) {
  const date = new Date(`${text}T00:00:00Z`);
  return !Number.isNaN(date.getTime()) && date.toISOString().slice(0, 10) === text;
}

export const month = (period) => day(`${period}-01`, { month: 'long', year: 'numeric' });

export function age(months) {
  const years = Math.floor(months / 12);
  const rest = months % 12;
  return [years && `${years} yr`, (rest || !years) && `${rest} mo`].filter(Boolean).join(' ');
}
