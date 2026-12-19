import { DecimalPipe, PercentPipe } from '@angular/common';
import { Component, OnInit, inject, input, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { ApiService, errorMessage } from '../core/api.service';
import { CoverType } from '../core/models';

/** Catalog list: the 7 cover types with their share of the dataset. */
@Component({
  selector: 'app-catalog-page',
  imports: [DecimalPipe, PercentPipe, RouterLink],
  template: `
    <h1>Cover type catalog</h1>
    @if (error()) { <p class="error" role="alert">{{ error() }}</p> }
    <ul class="cards">
      @for (t of types(); track t.id) {
        <li class="card">
          <h2><a [routerLink]="['/catalog', t.id]">{{ t.id }}. {{ t.name }}</a></h2>
          <p>{{ t.description }}</p>
          <p class="note">{{ t.count | number }} cells ({{ t.share | percent: '1.1-1' }}) · mean elevation {{ t.means['Elevation'] | number: '1.0-0' }} m</p>
        </li>
      }
    </ul>
  `,
})
export class CatalogPage {
  private readonly api = inject(ApiService);
  readonly types = signal<CoverType[]>([]);
  readonly error = signal('');

  constructor() {
    this.api.coverTypes().subscribe({ next: r => this.types.set(r.items), error: e => this.error.set(errorMessage(e)) });
  }
}

/** Catalog detail: statistics of one cover type and some example records. */
@Component({
  selector: 'app-cover-type-page',
  imports: [DecimalPipe, PercentPipe, RouterLink],
  template: `
    <p><a routerLink="/catalog">← All cover types</a></p>
    @if (error()) { <p class="error" role="alert">{{ error() }}</p> }
    @if (type(); as t) {
      <h1>{{ t.name }}</h1>
      <p>{{ t.description }}</p>
      <p>{{ t.count | number }} cells, {{ t.share | percent: '1.1-1' }} of the dataset.</p>
      <h2 id="averages">Average terrain</h2>
      <div class="scroll"><table>
        <tbody>
          @for (m of means(); track m[0]) {
            <tr><th scope="row">{{ m[0] }}</th><td>{{ m[1] | number: '1.1-1' }}</td></tr>
          }
        </tbody>
      </table></div>
      <h2 id="examples">Example records</h2>
      <ul>
        @for (r of t.sample_records ?? []; track r.record_id) {
          <li><a [routerLink]="['/records', r.record_id]">Record {{ r.record_id }}</a>: elevation {{ r.elevation }} m, slope {{ r.slope }}°</li>
        }
      </ul>
    }
  `,
})
export class CoverTypePage implements OnInit {
  private readonly api = inject(ApiService);
  readonly id = input.required<string>();      // bound from the :id route parameter
  readonly type = signal<CoverType | null>(null);
  readonly error = signal('');

  ngOnInit(): void {
    this.api.coverType(Number(this.id())).subscribe({ next: t => this.type.set(t), error: e => this.error.set(errorMessage(e)) });
  }

  means(): [string, number][] {
    return Object.entries(this.type()?.means ?? {});
  }
}
