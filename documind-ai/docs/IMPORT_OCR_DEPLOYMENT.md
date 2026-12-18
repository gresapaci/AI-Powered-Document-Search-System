# Import & OCR converter: deployment options

The converter (`converter/`, FastAPI + LibreOffice + OCRmyPDF/Tesseract) turns
DOCX, XLSX, TXT and scanned PDFs into a text PDF that the normal pipeline can
index. The app calls it through `DOCUMIND_CONVERTER_URL` and
`DOCUMIND_CONVERTER_TOKEN`.

## Current state

- Local / Docker Compose: works (`docker-compose.prod.yml` starts a `converter`
  service on the private network).
- Render Free production: no converter is configured. The Import & OCR tab now
  shows an unavailable notice instead of a form that always fails, and the
  endpoint answers `503 Import & OCR is not available in this deployment.`
- Direct PDF upload from the Documents page is unaffected.

## Why Render Free cannot host it

The image needs LibreOffice and Tesseract and a conversion peaks above 512 MB
of RAM, the Render Free limit. A free web service also sleeps after 15 minutes,
so a 60-200 s conversion would regularly start from a cold container.

## Candidate free hosts (not deployed, needs approval)

| Option | Fit | Notes |
| --- | --- | --- |
| Hugging Face Spaces, Docker SDK, CPU basic | Best | Free, 16 GB RAM, public HTTPS URL, Docker image supported. The Space must listen on port 7860 (`app_port`), sleeps after inactivity (first request is slow) and is public, so the bearer token is the only protection: use a long random `CONVERTER_TOKEN`. Do not upload private documents to a Space whose logs you do not control; documents are processed in memory and deleted, but treat the Space as a trusted host only if it is private. |
| Oracle Cloud Always Free VM | Possible | Enough RAM, but requires a card for identity verification and self-managed patching. |
| Cloud Run / Fly.io | Not free without billing | Excluded by the "no paid services" rule. |

## Steps if approved

1. Create a Docker Space with the converter folder; set `CONVERTER_TOKEN`
   (32+ random characters) as a Space secret; set the port to 7860 (change the
   `EXPOSE`/`CMD` port or set `app_port: 8090`).
2. On Render set `DOCUMIND_CONVERTER_URL` to the Space URL and
   `DOCUMIND_CONVERTER_TOKEN` to the same token.
3. The tab appears automatically (`GET .../advanced/import/status`).

Nothing in this repository deploys infrastructure.
