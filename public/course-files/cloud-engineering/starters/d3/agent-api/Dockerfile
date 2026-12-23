FROM python:3.13-slim
ARG APP_VERSION=1.0.0
ENV APP_VERSION=${APP_VERSION} PYTHONUNBUFFERED=1 PYTHONDONTWRITEBYTECODE=1
WORKDIR /app
COPY agent_api/ agent_api/
# A numeric user, so Kubernetes can check that it is not root.
USER 10001
EXPOSE 8080
CMD ["python", "-m", "agent_api.server"]
