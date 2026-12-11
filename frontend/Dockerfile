# syntax=docker/dockerfile:1
# OSPOD PWA — Vue/Vite build, then Nginx Alpine runtime.
FROM node:22-alpine AS build

WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci
COPY . .

# Public VITE_* values are embedded at build time; NEVER put secrets here.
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
      if [ -n "$val" ]; then printf '%s=%s\n' "$v" "$val" >> .env.production; fi; \
    done
RUN npm run build

FROM nginx:1.27-alpine
COPY docker/default.conf.template /etc/nginx/templates/default.conf.template
COPY --from=build /app/dist /usr/share/nginx/html
ENV BACKEND_URL=http://web
EXPOSE 80
HEALTHCHECK --interval=30s --timeout=3s --start-period=10s \
    CMD wget -qO- http://127.0.0.1/ >/dev/null || exit 1
