import type { CapacitorConfig } from '@capacitor/cli';

// رابط سيرفر وصلة. الإنتاج لازم يكون HTTPS.
// للتطوير على المحاكي: CAPACITOR_SERVER_URL=http://10.0.2.2:8000 (الـ HTTP مسموح بس لعناوين التطوير المحلية).
const serverUrl = process.env.CAPACITOR_SERVER_URL || 'http://10.0.2.2:8000';
const isLocalDev = /^http:\/\/(10\.0\.2\.2|localhost|127\.0\.0\.1)(:\d+)?(\/|$)/.test(serverUrl);

if (!serverUrl.startsWith('https://') && !isLocalDev) {
  throw new Error(`CAPACITOR_SERVER_URL must be HTTPS (got ${serverUrl})`);
}

const config: CapacitorConfig = {
  appId: 'com.wasla.store',
  appName: 'Wasla',
  webDir: 'public',
  server: {
    url: serverUrl,
    cleartext: isLocalDev,
  },
  android: {
    allowMixedContent: false,
  },
};

export default config;
