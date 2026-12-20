# SSL/TLS Certificates

This directory holds `cert.pem` and `key.pem` for TLS **inside the container**. Both files are gitignored
(`/docker/ssl/*.pem`); `.gitkeep` keeps the folder.

**Recommended for production:** terminate TLS in a reverse proxy in front of the container (nginx,
Traefik, Plesk) and leave the container on HTTP. Example and trusted-proxy settings:
[docs/deployment/DOCKER_PRODUCTION.md](../../docs/deployment/DOCKER_PRODUCTION.md). Use this directory only if
the container itself must answer on port 443.

Also set `DEFAULT_URI` to the `https://` address, so links in mails are built correctly.

## 1. Get a certificate

**Development (self-signed):**

```bash
cd docker/ssl
openssl req -x509 -nodes -days 365 -newkey rsa:2048 \
  -keyout key.pem -out cert.pem \
  -subj "/C=DE/O=Development/CN=localhost"
chmod 600 key.pem
chmod 644 cert.pem
```

**Production (Let's Encrypt, standalone):** port 80 must be free while certbot runs, so stop the container first.

```bash
docker compose -f docker-compose.prod.yml stop
sudo certbot certonly --standalone -d your-domain.com --email you@example.com --agree-tos
sudo cp /etc/letsencrypt/live/your-domain.com/fullchain.pem docker/ssl/cert.pem
sudo cp /etc/letsencrypt/live/your-domain.com/privkey.pem docker/ssl/key.pem
sudo chmod 600 docker/ssl/key.pem
```

**Certificate from a CA:** copy the certificate chain to `cert.pem` and the private key to `key.pem`.

## 2. Switch the container to HTTPS

`docker/nginx/ssl.conf` redirects port 80 to 443 and serves HTTPS with TLS 1.2/1.3. The image uses
`docker/nginx/default.conf` (HTTP only) and installs it as `/etc/nginx/sites-available/default`. Two lines of
`ssl.conf` do not fit the image and need a local copy:

1. `cp docker/nginx/ssl.conf docker/nginx/ssl.local.conf`
2. In the copy, change `fastcgi_pass unix:/run/php-fpm.sock;` to `fastcgi_pass 127.0.0.1:9000;`
   (the image's PHP-FPM listens on TCP 127.0.0.1:9000, there is no socket).
3. In the copy, delete the `add_header Content-Security-Policy …` line. The application sends its own
   nonce-based policy; the static one in `ssl.conf` still lists a CDN and `'unsafe-inline'`.
4. Mount the copy and the certificates in `docker-compose.prod.yml`:

```yaml
services:
  app:
    volumes:
      - ./docker/nginx/ssl.local.conf:/etc/nginx/sites-available/default:ro
      - ./docker/ssl:/etc/nginx/ssl:ro
```

Port 443 is already published (`APP_PORT_HTTPS`, default 443). Restart with
`docker compose --env-file .env.docker.local -f docker-compose.prod.yml up -d`.

The container health check calls `http://localhost/health`; with this setup it receives the 301 redirect,
which `curl -f` counts as healthy.

### Verify

```bash
openssl x509 -in docker/ssl/cert.pem -noout -enddate
curl -v https://localhost --insecure          # self-signed
openssl verify docker/ssl/cert.pem
# certificate and key belong together when both hashes match:
openssl x509 -noout -modulus -in docker/ssl/cert.pem | openssl md5
openssl rsa  -noout -modulus -in docker/ssl/key.pem  | openssl md5
```

## 3. Renewal

Let's Encrypt certificates run 90 days. Renew, copy and reload nginx in the container:

```bash
sudo certbot renew          # standalone needs port 80: stop the container first, or use a proxy-based method
sudo cp /etc/letsencrypt/live/your-domain.com/fullchain.pem docker/ssl/cert.pem
sudo cp /etc/letsencrypt/live/your-domain.com/privkey.pem docker/ssl/key.pem
docker exec isms-app-prod nginx -s reload
```

The container has no certbot and no webroot for `/.well-known/acme-challenge/`: `ssl.conf` points it to
`/var/www/certbot`, which is not mounted. For unattended renewal prefer a reverse proxy that handles
certificates itself.

## 4. What `ssl.conf` sets

- TLS 1.2 and 1.3, Mozilla intermediate cipher list, session cache, OCSP stapling
- Headers: HSTS, `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`
- Rate limits for login (`/de|en/login`) and `/api/`, upload limit 100 MB, 403 for the old public evidence paths

## Security

- Never commit `key.pem`; keep it at mode 600.
- Back up certificates in encrypted form.
- Minimum 2048-bit RSA or 256-bit ECC.

## Troubleshooting

| Symptom | Fix |
|---|---|
| 502 Bad Gateway after switching | `fastcgi_pass` still points to the socket (step 2) |
| nginx does not start, key error | `cert.pem` and `key.pem` do not match (hash check above), or the files are not readable |
| Browser warns "Not secure" | Expected with a self-signed certificate; trust it in the OS keychain for development |
| Mail links use `http://` | `DEFAULT_URI` is not set to the `https://` address |
