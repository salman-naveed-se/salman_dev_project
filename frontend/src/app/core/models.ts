// Shapes of the PHP REST API responses (see backend-php/src/App.php).

export interface User { id: number; name: string; email: string; }
export interface LoginResponse { token: string; expires_in: number; user: User; }

export interface Metrics { accuracy: number; precision: number; recall: number; f1: number; roc_auc: number; train_seconds?: number; }
export interface ModelInfo { key: string; label: string; type: string; metrics: Metrics; depth?: number | null; leaves?: number | null; }
export interface Comparison { ours: number | null; paper: number | null; delta: number | null; }
export interface Results {
  models: ModelInfo[];
  paper: { citation: string; dataset: string; model: string; metrics: Record<string, number | null>; note: string };
  comparison: Record<string, Record<string, Comparison>>;
}

export interface CoverType {
  id: number; name: string; description: string; count: number; share: number;
  means: Record<string, number>; sample_records?: RecordSummary[];
}
export interface RecordSummary {
  record_id: number; cover_type: number; cover_name: string; elevation: number; slope: number; distance_to_water: number;
}
export interface RecordDetail extends RecordSummary { columns: Record<string, number>; form_input: PredictionInput; }
export interface Page<T> { items: T[]; page: number; per_page: number; total: number; }

export type PredictionInput = Record<string, number>;
export interface ClassProbability { class: number; name: string; probability: number; }
export interface Prediction { model: string; prediction: number; name: string; confidence: number; probabilities: ClassProbability[]; }
export interface Submission extends Omit<Prediction, 'model'> { id: number; model: string; input: PredictionInput; note: string; created_at: string; }
