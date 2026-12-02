import { STATUS_TONES, statusLabel, type Subject } from '../lib/status';
import { Badge } from './Badge';

export function StatusBadge({ subject, status }: { subject: Subject; status: string }) {
  return <Badge tone={STATUS_TONES[subject][status] ?? 'neutral'}>{statusLabel(status)}</Badge>;
}
