/** Times are stored in UTC and shown in Manila (docs/API.md › Other rules). */
const DATE_TIME = new Intl.DateTimeFormat('en-PH', {
  timeZone: 'Asia/Manila',
  dateStyle: 'medium',
  timeStyle: 'short',
});
const DATE = new Intl.DateTimeFormat('en-PH', { timeZone: 'Asia/Manila', dateStyle: 'medium' });

export const dateTime = (iso: string) => DATE_TIME.format(new Date(iso));
export const date = (iso: string) => DATE.format(new Date(iso));
