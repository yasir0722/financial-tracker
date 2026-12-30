FROM python:3.12-slim

WORKDIR /app

COPY requirements.txt /app/requirements.txt
RUN pip install --no-cache-dir -r /app/requirements.txt

COPY poller.py /app/poller.py

ENTRYPOINT ["python", "/app/poller.py"]
