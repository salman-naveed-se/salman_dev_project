/**
 * Runtime configuration, loaded from /config.json before the app starts.
 * - ng serve (development): public/config.json -> "http://localhost:8080" (PHP API, cross-origin => CORS)
 * - Docker / EC2: the Nginx container rewrites config.json from API_BASE_URL (default "" => same origin,
 *   Nginx proxies /api/ to the PHP container), so no server address is baked into the build.
 */
export const runtimeConfig = { apiBaseUrl: 'http://localhost:8080' };

export async function loadRuntimeConfig(): Promise<void> {
  try {
    const res = await fetch('config.json', { cache: 'no-store' });
    if (res.ok) {
      const json = (await res.json()) as Partial<typeof runtimeConfig>;
      if (typeof json.apiBaseUrl === 'string') runtimeConfig.apiBaseUrl = json.apiBaseUrl.replace(/\/$/, '');
    }
  } catch {
    // Keep the development default when config.json is unavailable (e.g. unit tests).
  }
}
