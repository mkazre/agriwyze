export type ScanResult = {
  image_quality: 'good' | 'usable' | 'retake'; retake_advice: string; observed: string[]; diagnosis: string; confidence: number;
  severity: string; urgency: 'monitor' | 'this_week' | 'today' | 'emergency'; explanation: string; alternatives: { name: string; how_to_tell: string }[];
  actions_now: string[]; actions_today: string[]; actions_week: string[];
  treatments: { name: string; active_ingredient: string; how: string; needs_vet: boolean; withdrawal?: string; relative_cost: string; medicine?: string | null; dose?: string | null; days?: number | null; note?: string | null; give?: string; care?: string | null; table?: [string, string][] }[];
  confirm_with: string; contagious: boolean; notifiable: boolean; call_professional: boolean; human_risk: string; money_impact: string; prevention: string[]; questions: string[]; progress: string;
};
export type Scan = { id: number; subject: 'plant' | 'animal'; species: string; status: 'queued' | 'running' | 'done' | 'failed'; error: string | null; result: ScanResult | null; review_status: string; confirmed_diagnosis: string | null; created_at: string; treat?: { crop: boolean; heads: number | null; kg: number | null } | null };
