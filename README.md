# 共享資源預約系統

這是一個 Laravel 後端面試專案，目標是讓使用者預約會議室、印表機等共享資源。核心驗收案例是多人同時預約同一資源的重疊時段時，系統只接受一筆。

目前可在本機登入、查詢單日 48 格日曆、預約一段連續時段，以及查看、改期和取消自己的預約。管理員可設定開放時間及臨時停用資源，受影響的預約人會收到站內通知。線上展示待部署。

## 本機啟動

使用 Laravel 13、PHP 8.5 和 MySQL 8.4 LTS。請先啟動 Docker Desktop，使用 Linux 容器模式，並在專案根目錄執行。Windows 可用 PowerShell。

```powershell
Copy-Item .env.example .env
docker compose build app
docker compose run --rm --no-deps app composer install --no-interaction --prefer-dist
docker compose run --rm --no-deps app php artisan key:generate
docker compose up -d --wait db
docker compose run --rm app php artisan migrate
docker compose run --rm app php artisan db:seed --class=ReservationDemoSeeder
docker compose up -d app queue
```

從 Windows 瀏覽器開啟 [http://localhost:8000](http://localhost:8000)。如果連接埠已被使用，在本機 `.env` 加上 `APP_PORT=8001`，再執行 `docker compose up -d app`。

本機範例帳號為 `demo@example.test`，密碼為 `local-reservation-demo`。登入後可選三樓 A 會議室與日期，在日曆點一格選 30 分鐘，或再點一格選連續區間。按下「確認預約」後，日曆會更新該日期的預約狀態。

在「我的預約」可查看預約紀錄，並取消尚未開始的預約。取消後時段會立即釋出，列表仍會保留已取消的紀錄。若本機先前已初始化，更新程式後執行 `docker compose run --rm app php artisan migrate` 即可補上取消預約所需的欄位。

要改期時，從「我的預約」點該筆紀錄的「改期」，在同一資源的日曆選新時段。可重用標為「原預約」的時段。改期失敗時會保留原預約。

本機管理員帳號為 `admin@example.test`，密碼為 `local-admin-demo`。登入後從「資源管理」新增或編輯資源。調整開放時間時可先預覽受影響的預約筆數。已有本機資料時，執行遷移後再執行上方的範例資料指令即可加入管理員帳號。

要展示臨時停用，可先用一般帳號預約，再用管理員帳號從「資源管理」選擇「臨時停用」。設定和預約重疊的時段並確認後，日曆會顯示「臨時停用」。切回一般帳號，可在「通知」查看取消原因。站內通知由 `queue` 服務非同步處理，通常會在幾秒內顯示。

上述指令適用於首次初始化。如果已有 `.env` 與應用程式金鑰，保留原有設定。停止服務可執行 `docker compose down`。

## 執行測試

本機用獨立的 Compose 專案執行測試，讓測試資料庫與日常開發資料分開。先完成上面的本機初始化。

```powershell
docker compose -p reservations-test up -d --wait db
docker compose -p reservations-test run --rm app php artisan migrate
docker compose -p reservations-test run --rm app php artisan test
docker compose -p reservations-test down
```

GitHub Actions 使用同一份 Compose 設定，啟動 MySQL、執行遷移並跑測試。併發測試使用兩個獨立程序與 MySQL 連線，送出部分重疊的預約並檢查資料庫只留下成功預約的時段。通知測試使用真實的資料庫佇列驗證提交後派送及回滾不派送。

## 專案文件

- [正式環境 Docker 與驗收](docs/deployment.md)

- [需求與驗收案例](docs/requirements.md)
- [AI 協作規範](AGENTS.md)
- [AI 協作紀錄](docs/ai-workflow.md)
