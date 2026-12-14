import asyncio
import hmac
import os
from pathlib import Path
import subprocess
import tempfile

import pikepdf

from fastapi import FastAPI, HTTPException, Request
from fastapi.responses import Response

app = FastAPI(docs_url=None, redoc_url=None, openapi_url=None)
limit = 10 * 1024 * 1024
lock = asyncio.Lock()


def convert(data: bytes, kind: str, ocr: bool) -> bytes:
    with tempfile.TemporaryDirectory(prefix="dm-") as folder:
        root = Path(folder)
        src = root / f"input.{kind}"
        src.write_bytes(data)
        pdf = root / "input.pdf"
        if kind != "pdf":
            subprocess.run([
                "soffice", "--headless", "--nologo", "--nodefault",
                "--norestore", f"-env:UserInstallation={(root / 'profile').as_uri()}",
                "--convert-to", "pdf", "--outdir", str(root), str(src),
            ], check=True, timeout=60, stdout=subprocess.DEVNULL,
                stderr=subprocess.DEVNULL)
        if not pdf.is_file():
            raise ValueError("PDF conversion failed")
        if ocr:
            output = root / "ocr.pdf"
            subprocess.run([
                "ocrmypdf", "--skip-text", "--output-type", "pdf",
                "--jobs", "1", "--tesseract-timeout", "25",
                "-l", "eng+sqi", str(pdf), str(output),
            ], check=True, timeout=120, stdout=subprocess.DEVNULL,
                stderr=subprocess.DEVNULL)
            # The app's PHP text extractor cannot read PDF object streams,
            # which OCRmyPDF writes by default, so store a plain-object copy.
            plain = root / "ocr-plain.pdf"
            with pikepdf.open(output) as document:
                document.save(
                    plain,
                    object_stream_mode=pikepdf.ObjectStreamMode.disable,
                )
            pdf = plain
        if pdf.stat().st_size > limit:
            raise ValueError("PDF exceeds size limit")
        result = pdf.read_bytes()
        if not result.startswith(b"%PDF-"):
            raise ValueError("Not PDF")
        return result


@app.post("/convert")
async def import_document(request: Request, kind: str, ocr: bool = False):
    secret = os.environ.get("CONVERTER_TOKEN", "")
    if not secret or not hmac.compare_digest(
        request.headers.get("authorization", ""), f"Bearer {secret}"
    ):
        raise HTTPException(401)
    if kind not in {"pdf", "docx", "xlsx", "txt"}:
        raise HTTPException(415)
    if lock.locked():
        raise HTTPException(429, "Converter busy")
    async with lock:
        data = bytearray()
        async for chunk in request.stream():
            data.extend(chunk)
            if len(data) > limit:
                raise HTTPException(413)
        try:
            result = await asyncio.to_thread(convert, bytes(data), kind, ocr)
        except (subprocess.SubprocessError, OSError, ValueError):
            raise HTTPException(422, "Cannot convert this file")
        return Response(result, media_type="application/pdf")
