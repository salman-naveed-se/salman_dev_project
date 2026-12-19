import { Component, OnInit, inject, input, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { ApiService, errorMessage } from '../core/api.service';
import { AuthService } from '../core/auth.service';
import { ModelInfo, Prediction, PredictionInput, Submission } from '../core/models';

export const NUMERIC_FIELDS = [
  { key: 'Elevation', label: 'Elevation (m)', min: 1000, max: 4000 },
  { key: 'Aspect', label: 'Aspect (°)', min: 0, max: 360 },
  { key: 'Slope', label: 'Slope (°)', min: 0, max: 90 },
  { key: 'Horizontal_Distance_To_Hydrology', label: 'Distance to water (m)', min: 0, max: 1500 },
  { key: 'Vertical_Distance_To_Hydrology', label: 'Height above water (m)', min: -300, max: 700 },
  { key: 'Horizontal_Distance_To_Roadways', label: 'Distance to road (m)', min: 0, max: 8000 },
  { key: 'Hillshade_9am', label: 'Hillshade 9am (0-255)', min: 0, max: 255 },
  { key: 'Hillshade_Noon', label: 'Hillshade noon (0-255)', min: 0, max: 255 },
  { key: 'Hillshade_3pm', label: 'Hillshade 3pm (0-255)', min: 0, max: 255 },
  { key: 'Horizontal_Distance_To_Fire_Points', label: 'Distance to fire point (m)', min: 0, max: 8000 },
];
export const DEFAULT_INPUT: PredictionInput = {
  Elevation: 2596, Aspect: 51, Slope: 3, Horizontal_Distance_To_Hydrology: 258, Vertical_Distance_To_Hydrology: 0,
  Horizontal_Distance_To_Roadways: 510, Hillshade_9am: 221, Hillshade_Noon: 232, Hillshade_3pm: 148,
  Horizontal_Distance_To_Fire_Points: 6279, Wilderness_Area: 0, Soil_Type: 28,
};

/** The research feature form: send inputs to the PHP inference endpoint and (if logged in) save the result. */
@Component({
  selector: 'app-predict-page',
  imports: [FormsModule, RouterLink],
  template: `
    <h1>Predict a cover type</h1>
    <form (ngSubmit)="predict()" #f="ngForm">
      <div class="grid">
        <label>Model
          <select [(ngModel)]="model" name="model">
            @for (m of models(); track m.key) { <option [value]="m.key">{{ m.label }}</option> }
          </select>
        </label>
        @for (field of fields; track field.key) {
          <label>{{ field.label }}
            <input type="number" required [min]="field.min" [max]="field.max" [name]="field.key" [(ngModel)]="form[field.key]" />
          </label>
        }
        <label>Wilderness area
          <select [(ngModel)]="form['Wilderness_Area']" name="Wilderness_Area">
            @for (w of wilderness; track $index) { <option [ngValue]="$index">{{ w }}</option> }
          </select>
        </label>
        <label>Soil type (0-39)
          <input type="number" required min="0" max="39" name="Soil_Type" [(ngModel)]="form['Soil_Type']" />
        </label>
      </div>
      <button type="submit" class="primary" [disabled]="loading() || f.invalid">{{ loading() ? 'Predicting…' : 'Predict' }}</button>
    </form>

    @if (error()) { <p class="error" role="alert">{{ error() }}</p> }
    @if (prediction(); as p) {
      <div class="answer" aria-live="polite" data-testid="prediction">
        <strong>{{ p.name }}</strong> ({{ (p.confidence * 100).toFixed(1) }}% confidence)
        <ul>
          @for (c of p.probabilities.slice(0, 3); track c.class) { <li>{{ c.name }}: {{ (c.probability * 100).toFixed(1) }}%</li> }
        </ul>
        @if (auth.loggedIn()) {
          <label>Note (optional) <input name="note" [(ngModel)]="note" maxlength="200" /></label>
          <button type="button" (click)="save()" [disabled]="saving()">Save to my submissions</button>
        } @else {
          <p><a routerLink="/login">Log in</a> to save this result.</p>
        }
        @if (saved(); as s) { <p class="ok" role="status">Saved as submission #{{ s.id }}. <a routerLink="/submissions">View all</a></p> }
      </div>
    }
  `,
})
export class PredictPage implements OnInit {
  private readonly api = inject(ApiService);
  readonly auth = inject(AuthService);
  readonly record = input<string>();      // optional ?record= query parameter
  readonly fields = NUMERIC_FIELDS;
  readonly wilderness = ['Rawah', 'Neota', 'Comanche Peak', 'Cache la Poudre'];
  readonly models = signal<ModelInfo[]>([]);
  readonly prediction = signal<Prediction | null>(null);
  readonly saved = signal<Submission | null>(null);
  readonly loading = signal(false);
  readonly saving = signal(false);
  readonly error = signal('');
  form: PredictionInput = { ...DEFAULT_INPUT };
  model = 'proposed_tree';
  note = '';

  ngOnInit(): void {
    this.api.results().subscribe({ next: r => this.models.set(r.models), error: e => this.error.set(errorMessage(e)) });
    const id = Number(this.record());
    if (id > 0) this.api.record(id).subscribe({ next: r => (this.form = { ...r.form_input }) });
  }

  predict(): void {
    this.loading.set(true);
    this.error.set('');
    this.saved.set(null);
    this.api.predict(this.model, this.form).subscribe({
      next: p => { this.prediction.set(p); this.loading.set(false); },
      error: e => { this.prediction.set(null); this.loading.set(false); this.error.set(errorMessage(e)); },
    });
  }

  save(): void {
    this.saving.set(true);
    this.api.submit(this.model, this.form, this.note).subscribe({
      next: s => { this.saved.set(s); this.saving.set(false); },
      error: e => { this.saving.set(false); this.error.set(errorMessage(e)); },
    });
  }
}
