# The web client's toolchain: Node, pnpm (through corepack, pinned by web/package.json)
# and Playwright's Chromium. One image for the dev server, lint, unit tests and e2e,
# so the browser always matches the @playwright/test version in the lockfile.
FROM node:24-bookworm-slim

# Keep PLAYWRIGHT_VERSION equal to @playwright/test, and PNPM_VERSION to packageManager.
ARG PLAYWRIGHT_VERSION=1.65.1
ARG PNPM_VERSION=12.25.1
ARG UID=1000
ARG GID=1000

# pnpm's store goes in the pnpm-store volume. Left to itself, pnpm puts it on the
# filesystem of the project, which here is the repo mount.
ENV PLAYWRIGHT_BROWSERS_PATH=/ms-playwright \
    COREPACK_ENABLE_DOWNLOAD_PROMPT=0 \
    COREPACK_HOME=/opt/corepack \
    pnpm_config_store_dir=/home/node/.local/share/pnpm/store

RUN npx --yes playwright@${PLAYWRIGHT_VERSION} install --with-deps chromium \
    && chmod -R a+rX /ms-playwright \
    && corepack enable \
    && corepack install -g pnpm@${PNPM_VERSION} \
    && groupmod -g ${GID} node && usermod -u ${UID} -g ${GID} node \
    && mkdir -p /repo/web /home/node/.local/share/pnpm \
    && chown -R node:node /repo /opt/corepack /home/node/.local

USER node
# pnpm fetches its native binary on first run; do it now, not on every container start.
RUN pnpm --version
# The whole repo is mounted at /repo, so tests can read docs/ (doc-match tests).
WORKDIR /repo/web
