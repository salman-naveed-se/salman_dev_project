# Stage 1: build the Angular production bundle.
FROM node:26-alpine AS build
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY . .
RUN npx ng build --configuration production

# Stage 2: serve the static files with Nginx and proxy /api/ to the PHP container.
FROM nginx:1.29-alpine
COPY nginx/default.conf.template /etc/nginx/templates/default.conf.template
COPY nginx/40-runtime-config.sh /docker-entrypoint.d/40-runtime-config.sh
RUN chmod +x /docker-entrypoint.d/40-runtime-config.sh
COPY --from=build /app/dist/frontend/browser /usr/share/nginx/html

# BACKEND_UPSTREAM: where Nginx forwards /api/ (the Compose service name).
# API_BASE_URL: what the browser uses; "" = same origin (through this Nginx proxy).
ENV BACKEND_UPSTREAM=http://backend:80 \
    API_BASE_URL=""
EXPOSE 80
HEALTHCHECK --interval=10s --timeout=3s --retries=5 CMD wget -qO- http://127.0.0.1/ >/dev/null || exit 1
