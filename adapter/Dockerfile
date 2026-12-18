FROM python:3.11-slim
WORKDIR /app
COPY . .
RUN pip install --no-cache-dir fastapi==0.115.12 uvicorn==0.34.2 cassandra-driver==3.29.2
CMD ["uvicorn","main:app","--host","0.0.0.0","--port","8001"]
