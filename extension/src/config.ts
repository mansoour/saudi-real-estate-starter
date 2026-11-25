/**
 * The site this build talks to. Set SAAS_ORIGIN when building for staging or
 * production (`SAAS_ORIGIN=https://… npm run extension:build`); the manifest's host
 * permission is generated from the same value.
 */
export const SAAS_ORIGIN: string = import.meta.env.VITE_SAAS_ORIGIN ?? 'http://localhost:8010';
