export type Action = { uuid: string; type: string; data: unknown };

/** Unsent work, grouped by the farm it was written for, in the order it was written. */
export function byFarm(items: { uuid: string; body: string }[], open: number | null): [number | undefined, Action[]][] {
  const out = new Map<number | undefined, Action[]>();
  for (const q of items) {
    const { farm, ...rest } = JSON.parse(q.body) as { farm?: number | null; type: string; data: unknown };
    // Work saved by an older version of the app has no farm: it could only be the open one.
    const id = farm ?? open ?? undefined;
    out.set(id, [...(out.get(id) ?? []), { uuid: q.uuid, ...rest }]);
  }
  return [...out];
}
