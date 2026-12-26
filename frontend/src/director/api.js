// API client for the /director pages. Deliberately separate from
// src/assets/call-api.js and the admin store: the director token is a
// 'director'-ability Sanctum token (POST /api/app/link-login) that the server
// refuses on every regular admin route, and it lives under its own
// localStorage key so it never mixes with an admin login on the same browser.

import { makeAuditionManageApi } from "src/assets/audition-manage-api";
import { offline } from "src/director/state";

const TOKEN_KEY = "act-director-token";
const USER_KEY = "act-director-user";
// Last-known copy of each director API response, for offline viewing.
// Removed with the token so the next person on a shared device sees nothing.
const CACHE_PREFIX = "act-director-cache:";

const read = (key) => {
  try {
    return localStorage.getItem(key);
  } catch {
    return null;
  }
};
const write = (key, value) => {
  try {
    if (value === null) localStorage.removeItem(key);
    else localStorage.setItem(key, value);
  } catch {
    // storage blocked (private mode etc.) — pairing just won't persist
  }
};

export const getToken = () => read(TOKEN_KEY);

export const getUser = () => {
  try {
    return JSON.parse(read(USER_KEY) || "null");
  } catch {
    return null;
  }
};

export const clearSession = () => {
  write(TOKEN_KEY, null);
  write(USER_KEY, null);
  try {
    Object.keys(localStorage)
      .filter((key) => key.startsWith(CACHE_PREFIX))
      .forEach((key) => localStorage.removeItem(key));
  } catch {
    // storage blocked — nothing was cached either
  }
};

/**
 * Error thrown for any non-2xx response. `status` is the HTTP status;
 * `body` is the parsed JSON (for 403s from the director API it carries
 * `reason`: 'ended' | 'not_started' | 'no_access' | 'not_app_token').
 */
export class DirectorApiError extends Error {
  constructor(status, body) {
    super(body?.message || `Request failed (${status})`);
    this.status = status;
    this.body = body || {};
  }
}

const request = async (method, path, payload, { auth = true } = {}) => {
  const headers = { Accept: "application/json" };
  if (payload !== undefined) headers["Content-Type"] = "application/json";
  if (auth) {
    const token = getToken();
    if (!token) throw new DirectorApiError(401, { message: "Not paired" });
    headers.Authorization = `Bearer ${token}`;
  }

  let response;
  try {
    response = await fetch(`/api${path}`, {
      method,
      headers,
      body: payload !== undefined ? JSON.stringify(payload) : undefined,
      cache: "no-store",
    });
  } catch {
    offline.value = true;
    throw new DirectorApiError(0, { message: "Can't reach the server. Check your internet connection." });
  }

  let body = null;
  try {
    body = await response.json();
  } catch {
    // non-JSON body
  }

  offline.value = false;

  if (!response.ok) {
    // Token revoked/deleted (or user removed): forget it so the page drops
    // back to Setup instead of retrying forever.
    if (response.status === 401 && auth) clearSession();
    throw new DirectorApiError(response.status, body);
  }

  return body;
};

/**
 * Sign this browser in with the link an admin emailed. If it was already
 * signed in, the old session is dropped (here and on the server) so opening
 * the link again doesn't pile up devices.
 */
export const signInWithLink = async (linkToken) => {
  const body = await request(
    "POST",
    "/app/link-login",
    { token: linkToken, device_name: deviceName() },
    { auth: false },
  );
  if (getToken()) await unpair().catch(() => {});
  clearPendingLogin();
  write(TOKEN_KEY, body.token);
  write(USER_KEY, JSON.stringify(body.user));
};

// ---- Email sign-in (no codes to type) ----
// The screen that asks keeps {request_id, secret, email, expires_at} here and
// polls claimEmailLogin(); tapping the emailed link (any browser or device)
// approves it. See DirectorEmailLoginController.
const PENDING_KEY = "act-director-login-pending";

export const getPendingLogin = () => {
  try {
    const pending = JSON.parse(read(PENDING_KEY) || "null");
    return pending && new Date(pending.expires_at).getTime() > Date.now() - 10 * 60 * 1000 ? pending : null;
  } catch {
    return null;
  }
};

export const clearPendingLogin = () => write(PENDING_KEY, null);

export const requestEmailLogin = async (email) => {
  const body = await request(
    "POST",
    "/app/email-login",
    { email: email.trim(), device_name: deviceName() },
    { auth: false },
  );
  const pending = { ...body, email: email.trim() };
  write(PENDING_KEY, JSON.stringify(pending));
  return pending;
};

/** 'pending' | 'expired' | 'success' (this device is now signed in). */
export const claimEmailLogin = async () => {
  const pending = getPendingLogin();
  if (!pending) return "expired";
  const body = await request(
    "POST",
    "/app/email-login/claim",
    { request_id: pending.request_id, secret: pending.secret },
    { auth: false },
  );
  if (body.status === "success") {
    write(TOKEN_KEY, body.token);
    write(USER_KEY, JSON.stringify(body.user));
    clearPendingLogin();
  }
  return body.status;
};

export const fetchLoginLink = (token) =>
  request("GET", `/app/email-login/link/${encodeURIComponent(token)}`, undefined, { auth: false });

export const approveLoginLink = (token) =>
  request("POST", `/app/email-login/link/${encodeURIComponent(token)}/approve`, undefined, { auth: false });

export const unpair = async () => {
  try {
    await request("POST", "/app/unpair");
  } finally {
    clearSession();
  }
};

/**
 * GET with an offline fallback. Resolves to { data, at, stale }: `at` is when
 * the data was fetched (ms epoch); `stale` is true when the server couldn't
 * be reached and this is the last-known copy instead. Any other error (401,
 * 403, no saved copy) is thrown as usual.
 */
const cachedGet = async (key, path) => {
  try {
    const data = await request("GET", path);
    const at = Date.now();
    write(CACHE_PREFIX + key, JSON.stringify({ data, at }));
    return { data, at, stale: false };
  } catch (e) {
    if (e.status === 0) {
      try {
        const saved = JSON.parse(read(CACHE_PREFIX + key) || "null");
        if (saved) return { ...saved, stale: true };
      } catch {
        // corrupt entry — fall through to the original error
      }
    }
    throw e;
  }
};

export const fetchShows = () => cachedGet("shows", "/director/shows");
export const fetchSales = (showId) => cachedGet(`sales:${showId}`, `/director/shows/${showId}/sales`);

// Audition tab. Not cached for offline: it's an editing form.
export const fetchAudition = (showId) => request("GET", `/director/shows/${showId}/audition`);
export const saveAudition = (showId, payload) => request("PUT", `/director/shows/${showId}/audition`, payload);
export const fetchBuildStatus = (showId) => request("GET", `/director/shows/${showId}/audition/build-status`);

/**
 * Scripts/sides + registrations, through the client shared with the admin
 * Auditions page. A 401 drops this device's token, same as request().
 */
export const auditionManageApi = (showId) =>
  makeAuditionManageApi({
    base: `/api/director/shows/${showId}`,
    token: getToken,
    onHttpError: (status) => {
      if (status === 401) clearSession();
    },
  });

/** A readable device name, e.g. "Safari on iPhone". */
const guessDeviceName = () => {
  const ua = navigator.userAgent;
  const device = /iPhone/.test(ua)
    ? "iPhone"
    : /iPad/.test(ua) || (/Macintosh/.test(ua) && navigator.maxTouchPoints > 1)
      ? "iPad"
      : /Android/.test(ua)
        ? "Android"
        : /Windows/.test(ua)
          ? "Windows"
          : /Macintosh|Mac OS X/.test(ua)
            ? "Mac"
            : /Linux/.test(ua)
              ? "Linux"
              : "this device";
  const browser = /Edg\//.test(ua)
    ? "Edge"
    : /OPR\//.test(ua)
      ? "Opera"
      : /Firefox\/|FxiOS/.test(ua)
        ? "Firefox"
        : /Chrome\/|CriOS/.test(ua)
          ? "Chrome"
          : /Safari\//.test(ua)
            ? "Safari"
            : "Browser";
  return `${browser} on ${device}`;
};

/** Running as an installed app (home screen / desktop install). */
export const isStandalone = () =>
  window.matchMedia?.("(display-mode: standalone)").matches || window.navigator.standalone === true;

const deviceName = () => guessDeviceName() + (isStandalone() ? " (app)" : "");
