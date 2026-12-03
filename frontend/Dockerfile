# syntax=docker/dockerfile:1

# ---- Tahap 1: build ----
FROM node:22-alpine AS build
WORKDIR /app

COPY package.json package-lock.json ./
RUN npm ci

COPY . .

# Variabel VITE_* ditanam ke JS saat build (bukan saat container jalan). JANGAN isi rahasia.
# Hanya yang terisi yang ditulis ke .env.production, agar nilai bawaan aplikasi tidak tertimpa string kosong.
ARG VITE_API_BASE_URL=/api
ARG VITE_ROUTING_PROVIDER=
ARG VITE_VALHALLA_URL=
ARG VITE_OSRM_URL=
ARG VITE_TRUCK_CLASS=
ARG VITE_GEOFENCE_ENABLED=
ARG VITE_GEOFENCE_RADIUS_M=
ARG VITE_P2H_PULANG_SINCE=
RUN set -eu; : > .env.production; \
    for v in VITE_API_BASE_URL VITE_ROUTING_PROVIDER VITE_VALHALLA_URL VITE_OSRM_URL VITE_TRUCK_CLASS \
             VITE_GEOFENCE_ENABLED VITE_GEOFENCE_RADIUS_M VITE_P2H_PULANG_SINCE; do \
      val="$(printenv "$v" || true)"; \
      if [ -n "$val" ]; then echo "$v=$val" >> .env.production; fi; \
    done; \
    echo "--- .env.production:"; cat .env.production
RUN npm run build

# ---- Tahap 2: web server ----
FROM nginx:1.27-alpine
# Berkas di /etc/nginx/templates/*.template diproses envsubst saat start (hanya variabel yang didefinisikan).
COPY docker/default.conf.template /etc/nginx/templates/default.conf.template
COPY --from=build /app/dist /usr/share/nginx/html

# Alamat backend OSPOD, dapat diganti saat `docker run`/compose tanpa build ulang.
ENV BACKEND_URL=http://host.docker.internal:8001
EXPOSE 80
HEALTHCHECK --interval=30s --timeout=3s --start-period=10s CMD wget -qO- http://127.0.0.1/healthz >/dev/null || exit 1
