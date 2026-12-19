import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { App } from './app';
import { ApiService, errorMessage } from './core/api.service';
import { AuthService } from './core/auth.service';
import { runtimeConfig } from './core/config';
import { DEFAULT_INPUT, NUMERIC_FIELDS } from './pages/predict.page';

describe('App shell', () => {
  beforeEach(async () => {
    localStorage.clear();
    await TestBed.configureTestingModule({
      imports: [App],
      providers: [provideRouter([]), provideHttpClient(), provideHttpClientTesting()],
    }).compileComponents();
  });

  it('creates the app', () => {
    expect(TestBed.createComponent(App).componentInstance).toBeTruthy();
  });

  it('shows login and register links when logged out', async () => {
    const fixture = TestBed.createComponent(App);
    await fixture.whenStable();
    const text = (fixture.nativeElement as HTMLElement).textContent ?? '';
    expect(text).toContain('Log in');
    expect(text).toContain('Register');
  });
});

describe('ApiService', () => {
  let api: ApiService;
  let http: HttpTestingController;

  beforeEach(() => {
    runtimeConfig.apiBaseUrl = 'http://api.test';
    TestBed.configureTestingModule({ providers: [provideHttpClient(), provideHttpClientTesting()] });
    api = TestBed.inject(ApiService);
    http = TestBed.inject(HttpTestingController);
  });

  afterEach(() => http.verify());

  it('posts the model key and features to /api/predict', () => {
    api.predict('proposed_tree', DEFAULT_INPUT).subscribe(p => expect(p.name).toBe('Aspen'));
    const req = http.expectOne('http://api.test/api/predict');
    expect(req.request.method).toBe('POST');
    expect(req.request.body.model).toBe('proposed_tree');
    expect(req.request.body.Elevation).toBe(2596);
    req.flush({ model: 'proposed_tree', prediction: 5, name: 'Aspen', confidence: 1, probabilities: [] });
  });

  it('sends pagination and filter for records', () => {
    api.records(2, 7).subscribe();
    const req = http.expectOne(r => r.url === 'http://api.test/api/records');
    expect(req.request.params.get('page')).toBe('2');
    expect(req.request.params.get('cover_type')).toBe('7');
    req.flush({ items: [], page: 2, per_page: 20, total: 0 });
  });
});

describe('AuthService', () => {
  beforeEach(() => {
    localStorage.clear();
    runtimeConfig.apiBaseUrl = 'http://api.test';
    TestBed.configureTestingModule({ providers: [provideHttpClient(), provideHttpClientTesting()] });
  });

  it('stores the session after login and clears it on logout', () => {
    const auth = TestBed.inject(AuthService);
    const http = TestBed.inject(HttpTestingController);
    auth.login('a@b.co', 'secret123').subscribe();
    http.expectOne('http://api.test/api/auth/login').flush({ token: 'abc', expires_in: 60, user: { id: 1, name: 'A', email: 'a@b.co' } });
    expect(auth.loggedIn()).toBe(true);
    expect(localStorage.getItem('covertype.session')).toContain('abc');

    auth.logout();
    http.expectOne('http://api.test/api/auth/logout').flush({});
    expect(auth.loggedIn()).toBe(false);
  });
});

describe('Form schema and errors', () => {
  it('has the 10 numeric Covertype inputs plus the 2 categorical ones', () => {
    expect(NUMERIC_FIELDS.length).toBe(10);
    expect(Object.keys(DEFAULT_INPUT).length).toBe(12);
  });

  it('turns API errors into readable messages', () => {
    expect(errorMessage({ error: { error: 'Slope must be between 0 and 90.' } })).toBe('Slope must be between 0 and 90.');
    expect(errorMessage({ status: 0 })).toContain('Cannot reach the API');
  });
});
