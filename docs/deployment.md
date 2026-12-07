# 正式環境 Docker 與驗收

正式環境以 Nginx 接收 HTTP 請求，PHP-FPM 提供 Laravel，Queue worker 使用相同的應用程式映像。MySQL 使用獨立的持久磁碟。正式環境與一般開發環境可用不同的 Compose 專案名稱分開執行。

## 在 Windows 本機演練

在 repo 根目錄用 PowerShell 建置映像，並為此次演練產生獨立的金鑰與資料庫密碼。

```powershell
docker build -f Dockerfile.production --target app -t booking-app:local .
docker build -f Dockerfile.production --target web -t booking-web:local .
$rng = [System.Security.Cryptography.RandomNumberGenerator]::Create()
$keyBytes = New-Object byte[] 32
$rng.GetBytes($keyBytes)
$env:APP_KEY = 'base64:' + [Convert]::ToBase64String($keyBytes)
$passwordBytes = New-Object byte[] 24
$rng.GetBytes($passwordBytes)
$env:DB_PASSWORD = [Convert]::ToBase64String($passwordBytes)
$env:APP_URL = 'http://localhost:8080'
$env:SESSION_SECURE_COOKIE = 'false'
```

在同一個終端機啟動隔離的資料庫、執行遷移，再啟動網站與 worker。以下範例資料指令適用於此本機演練。

```powershell
docker compose -f compose.production.yaml -p booking-prod-smoke up -d --wait db
docker compose -f compose.production.yaml -p booking-prod-smoke run --rm app php artisan migrate --force
docker compose -f compose.production.yaml -p booking-prod-smoke run --rm -e APP_ENV=local app php artisan db:seed --class=ReservationDemoSeeder
docker compose -f compose.production.yaml -p booking-prod-smoke up -d app web queue
```

開啟 [http://localhost:8080](http://localhost:8080)。以一般帳號登入並預約，再用管理員確認停用。回到一般帳號，驗證預約已取消、日曆顯示臨時停用，並在通知頁收到原因。

完成後可執行 `docker compose -f compose.production.yaml -p booking-prod-smoke down` 停止服務。若要重複使用同一演練資料庫，須保留原資料庫密碼。

## VPS 上線準備

以 `.env.production.example` 為範本，在 VPS 保存獨立的 `APP_KEY` 與資料庫密碼。正式 HTTPS 環境設定 `APP_URL` 為公開網址，並使用安全 Cookie。Nginx 目前只發布到主機的 loopback，供本機演練及後續 HTTPS 入口轉送。PHP-FPM 和 MySQL 留在容器網路。

## 映像發布與版本

PR 的 GitHub Actions 在 MySQL 測試通過後建置正式映像。推送至 `main` 並通過測試時，Actions 會把 PHP 與 Nginx 映像發布到 GitHub Container Registry（GHCR）。兩個映像都用完整 commit SHA 標記，VPS 使用同一個 SHA，讓程式和靜態檔案來自同一次建置。

在 VPS 的 `.env.production` 設定以下兩個值，把 `COMMIT_SHA` 換成已完成發布的完整 SHA。

```dotenv
BOOKING_APP_IMAGE=ghcr.io/ljs1022/shared-resource-booking-app:COMMIT_SHA
BOOKING_WEB_IMAGE=ghcr.io/ljs1022/shared-resource-booking-web:COMMIT_SHA
```

新發布的 GHCR 套件預設為私人。有權限的帳戶可用具備 `read:packages` 的 classic PAT 登入 GHCR，再拉取映像。若套件已設為公開，VPS 可直接拉取。[GitHub Container Registry 說明](https://docs.github.com/en/packages/working-with-a-github-packages-registry/working-with-the-container-registry)

```sh
sudo docker compose --env-file .env.production -f compose.production.yaml pull
```

VPS 的 HTTPS 和遠端部署接線留待上線階段。小型主機先用兩個 PHP-FPM 程序和 128 MiB MySQL buffer pool 作為起始設定，部署後再量測實際用量。
