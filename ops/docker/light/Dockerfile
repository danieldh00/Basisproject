# syntax=docker/dockerfile:1
# Computes the light of the lifelike rooms (ADR 0103): Blender as a Python module, without a screen and without network.
# Build from the repo root: docker build -f ops/docker/light/Dockerfile .
# Its tag (`light-1`, next to the app image) is the version of the package format, not of the app: it only changes with
# this folder.
FROM python:3.13-slim@sha256:8ecf205d1da0963036b80808e1d91b2a92c6eb305ecf9e663b5b4934e33d0f1f
# The libraries of a screen: Blender asks for them when it loads, also when it draws nothing.
RUN set -eux; \
    apt-get update; \
    apt-get upgrade -y; \
    apt-get install -y --no-install-recommends libgl1 libice6 libsm6 libx11-6 libxext6 libxfixes3 libxi6 libxkbcommon0 libxrender1 libxt6t64; \
    rm -rf /var/lib/apt/lists/*
COPY ops/docker/light/requirements.txt /tmp/requirements.txt
RUN pip install --no-cache-dir --no-compile --root-user-action=ignore --require-hashes -r /tmp/requirements.txt \
    && pip uninstall -y --root-user-action=ignore pip \
    && rm /tmp/requirements.txt
COPY ops/docker/light/light /opt/light
# The same user as in the app image: they share one folder.
RUN install -d -o 82 -g 82 -m 0750 /light
ENV HOME=/tmp PYTHONDONTWRITEBYTECODE=1 PYTHONUNBUFFERED=1
USER 82:82
HEALTHCHECK --interval=60s --timeout=5s --start-period=30s CMD ["sh", "-c", "test -n \"$(find /tmp/beat -mmin -3)\""]
CMD ["nice", "-n", "19", "python", "/opt/light/worker.py"]
