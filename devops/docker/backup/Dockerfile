# syntax=docker/dockerfile:1.7
# Backup of PostgreSQL and photos to an external restic repository (encryption, deduplication, retention).
# Built in CI as ghcr.io/<owner>/<repo>/backup; context is the repository root.
FROM alpine:3.22

RUN apk add --no-cache bash curl postgresql17-client restic tzdata ca-certificates openssh-client

COPY --chmod=755 devops/docker/backup/bin/ /usr/local/bin/
COPY devops/docker/backup/crontab /etc/crontabs/root

ENV TZ=Europe/Kyiv \
    MEDIA_DIR=/var/storage/media

ENTRYPOINT ["backup-entrypoint"]
CMD ["crond", "-f", "-l", "6"]
