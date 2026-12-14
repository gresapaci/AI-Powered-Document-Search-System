FROM ubuntu:24.04
ENV DEBIAN_FRONTEND=noninteractive HOME=/tmp
RUN apt-get update && apt-get install -y --no-install-recommends \
    python3 python3-fastapi python3-uvicorn \
    libreoffice-writer libreoffice-calc ocrmypdf \
    tesseract-ocr-eng tesseract-ocr-sqi fonts-dejavu-core \
    && rm -rf /var/lib/apt/lists/*
WORKDIR /app
COPY app.py /app/app.py
USER 10001:10001
EXPOSE 8090
CMD ["python3", "-m", "uvicorn", "app:app", "--host", "0.0.0.0", "--port", "8090", "--workers", "1"]
