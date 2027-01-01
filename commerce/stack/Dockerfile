FROM node:24-bookworm-slim@sha256:57701ab7c5e907b8a28c043c4ae5dad66156fc2016bc05602f07d688cf2c0202 AS storefront
WORKDIR /app
COPY package*.json ./
RUN npm ci --no-audit --no-fund
COPY tsconfig.json postcss.config.mjs ./
CMD ["npm","run","dev","--","--webpack","--hostname","0.0.0.0"]

FROM wordpress:7.2-php8.3-apache@sha256:02ef7e6591ddaf2d34d17412c4b2119a49097a125739e59ff4cac4c7866e47e8 AS shop
RUN set -eu; for plugin in woocommerce.11.4.2 woocommerce-gateway-stripe.11.3.0; do \
    curl -fsSL --retry 3 "https://downloads.wordpress.org/plugin/$plugin.zip" -o /tmp/plugin.zip; \
    php -r '$z=new ZipArchive; if ($z->open("/tmp/plugin.zip") !== true || !$z->extractTo("/usr/src/wordpress/wp-content/plugins")) exit(1);'; \
    done; rm /tmp/plugin.zip

FROM stripe/stripe-cli:v1.57.0@sha256:06cd14c5758daa6f7b5155b911a8d7b6c0499d069fdad5f3a05a6e4d11779585 AS stripe-cli
FROM node:24-bookworm-slim@sha256:57701ab7c5e907b8a28c043c4ae5dad66156fc2016bc05602f07d688cf2c0202 AS listener
COPY --from=stripe-cli /bin/stripe /bin/stripe
COPY --from=stripe-cli /etc/ssl/certs/ca-certificates.crt /etc/ssl/certs/ca-certificates.crt
CMD ["node", "/listener.mjs"]
