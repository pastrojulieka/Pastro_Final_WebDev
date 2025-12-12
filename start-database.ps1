# PowerShell script to start Docker containers for the database

Write-Host "Checking Docker Desktop status..." -ForegroundColor Yellow

# Check if Docker is running
try {
    docker ps 2>&1 | Out-Null
    if ($LASTEXITCODE -eq 0) {
        Write-Host "Docker is running!" -ForegroundColor Green
        Write-Host "Starting MySQL container..." -ForegroundColor Yellow
        docker-compose up -d
        if ($LASTEXITCODE -eq 0) {
            Write-Host "Database containers started successfully!" -ForegroundColor Green
            Write-Host "Waiting for MySQL to be ready..." -ForegroundColor Yellow
            Start-Sleep -Seconds 5
            docker-compose ps
        } else {
            Write-Host "Failed to start containers. Please check Docker Desktop is running." -ForegroundColor Red
        }
    }
} catch {
    Write-Host "`nDocker Desktop is not running!" -ForegroundColor Red
    Write-Host "`nPlease:" -ForegroundColor Yellow
    Write-Host "1. Start Docker Desktop from the Start menu" -ForegroundColor White
    Write-Host "2. Wait for Docker Desktop to fully start (whale icon in system tray)" -ForegroundColor White
    Write-Host "3. Run this script again or execute: docker-compose up -d" -ForegroundColor White
    Write-Host "`nOr manually start Docker Desktop and run: docker-compose up -d" -ForegroundColor Cyan
}

