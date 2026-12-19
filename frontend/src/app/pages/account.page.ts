import { DatePipe } from '@angular/common';
import { Component, OnInit, inject, input, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { Router, RouterLink } from '@angular/router';
import { ApiService, errorMessage } from '../core/api.service';
import { AuthService } from '../core/auth.service';
import { Submission } from '../core/models';

@Component({
  selector: 'app-login-page',
  imports: [FormsModule, RouterLink],
  template: `
    <h1>Log in</h1>
    <form class="narrow" (ngSubmit)="submit()" #f="ngForm">
      <label>Email <input type="email" name="email" required autocomplete="email" [(ngModel)]="email" /></label>
      <label>Password <input type="password" name="password" required autocomplete="current-password" [(ngModel)]="password" /></label>
      <button type="submit" class="primary" [disabled]="f.invalid || busy()">Log in</button>
    </form>
    @if (error()) { <p class="error" role="alert">{{ error() }}</p> }
    <p>No account? <a routerLink="/register">Register</a></p>
  `,
})
export class LoginPage {
  private readonly auth = inject(AuthService);
  private readonly router = inject(Router);
  readonly next = input<string>();
  readonly busy = signal(false);
  readonly error = signal('');
  email = '';
  password = '';

  submit(): void {
    this.busy.set(true);
    this.auth.login(this.email, this.password).subscribe({
      next: () => this.router.navigateByUrl(this.next() || '/submissions'),
      error: e => { this.busy.set(false); this.error.set(errorMessage(e)); },
    });
  }
}

@Component({
  selector: 'app-register-page',
  imports: [FormsModule, RouterLink],
  template: `
    <h1>Create an account</h1>
    <form class="narrow" (ngSubmit)="submit()" #f="ngForm">
      <label>Name <input name="name" required maxlength="80" autocomplete="name" [(ngModel)]="name" /></label>
      <label>Email <input type="email" name="email" required autocomplete="email" [(ngModel)]="email" /></label>
      <label>Password (min. 8 characters)
        <input type="password" name="password" required minlength="8" autocomplete="new-password" [(ngModel)]="password" />
      </label>
      <button type="submit" class="primary" [disabled]="f.invalid || busy()">Register</button>
    </form>
    @if (error()) { <p class="error" role="alert">{{ error() }}</p> }
    <p>Already registered? <a routerLink="/login">Log in</a></p>
  `,
})
export class RegisterPage {
  private readonly api = inject(ApiService);
  private readonly auth = inject(AuthService);
  private readonly router = inject(Router);
  readonly busy = signal(false);
  readonly error = signal('');
  name = '';
  email = '';
  password = '';

  submit(): void {
    this.busy.set(true);
    this.api.register({ name: this.name, email: this.email, password: this.password }).subscribe({
      // Log straight in after registering.
      next: () => this.auth.login(this.email, this.password).subscribe(() => this.router.navigateByUrl('/predict')),
      error: e => { this.busy.set(false); this.error.set(errorMessage(e)); },
    });
  }
}

/** The logged-in user's saved predictions. */
@Component({
  selector: 'app-submissions-page',
  imports: [DatePipe, RouterLink],
  template: `
    <h1>My submissions</h1>
    @if (error()) { <p class="error" role="alert">{{ error() }}</p> }
    @if (items().length === 0 && !error()) {
      <p>No saved predictions yet. <a routerLink="/predict">Make one</a>.</p>
    } @else {
      <div class="scroll"><table>
        <thead><tr><th>#</th><th>Date</th><th>Model</th><th>Elevation</th><th>Prediction</th><th>Confidence</th><th>Note</th></tr></thead>
        <tbody>
          @for (s of items(); track s.id) {
            <tr>
              <th scope="row">{{ s.id }}</th><td>{{ s.created_at | date: 'medium' }}</td><td>{{ s.model }}</td>
              <td>{{ s.input['Elevation'] }}</td><td>{{ s.name }}</td><td>{{ (s.confidence * 100).toFixed(1) }}%</td><td>{{ s.note }}</td>
            </tr>
          }
        </tbody>
      </table></div>
    }
  `,
})
export class SubmissionsPage implements OnInit {
  private readonly api = inject(ApiService);
  private readonly auth = inject(AuthService);
  readonly items = signal<Submission[]>([]);
  readonly error = signal('');

  ngOnInit(): void {
    this.api.submissions().subscribe({
      next: r => this.items.set(r.items),
      error: e => {
        if ((e as { status?: number }).status === 401) this.auth.clear();
        this.error.set(errorMessage(e));
      },
    });
  }
}
