# Security policy

## Supported versions

The latest released version of Sar-Zar receives security fixes.

## Reporting a vulnerability

Please do **not** open a public issue. Report privately through
[GitHub security advisories](https://github.com/amirmohagheghiyan/sar-zar/security/advisories/new)
or through the contact form at https://sardinaweb.com/.

We aim to answer within 5 working days and to ship a fix as fast as possible.

## How Sar-Zar handles secrets

- API tokens are encrypted at rest with libsodium (`sodium_crypto_secretbox`, key derived from `wp_salt( 'auth' )`). If libsodium is missing, AES-256-GCM is used.
- Tokens are shown masked (last 4 characters) and are never sent to the browser, logged, exported or included in REST responses.
- Tokens are sent only to the endpoint of the connection they belong to.
