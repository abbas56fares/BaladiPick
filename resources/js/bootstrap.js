/*
 * Nothing in the application uses axios — every request is a plain `fetch` with
 * the CSRF token read from the meta tag — so it is not shipped. Removing it
 * took the client bundle from 61 kB to roughly 3 kB.
 *
 * This file stays as the place for genuinely global setup.
 */
