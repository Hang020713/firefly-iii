# 在 TrueNAS 部署這個 Firefly III fork

這份文件給目前已經在 TrueNAS 上跑官方 Firefly III 的人。這次沒有連上正式 NAS，也沒有讀取或寫入正式資料、密碼、Token 或 `APP_KEY`。映像也不會在這次修改裡自動發布。

## 先確認現況

這個 fork 的程式版本是 **6.7.14**（`config/firefly.php` 的 `version`）。分支工作是加在這個版本上，沒有把 Firefly III 升到更新的版號。

官方 `fireflyiii/core` 映像由 Azure 建置，應用程式 repo 本身沒有可以單獨 `docker build` 的 Dockerfile。官方基底是 [`fireflyiii/base`](https://github.com/firefly-iii/base-image)：PHP 8.5、nginx，以及啟動時會呼叫的 `/usr/local/bin/entrypoint.sh`。官方穩定版映像同時提供 `linux/amd64` 與 `linux/arm64`。

在改映像之前，請在 TrueNAS 自己確認這兩件事：

1. 目前 App 使用的映像與 tag。在 Apps 裡打開 Firefly III，看 image 是不是 `fireflyiii/core:version-6.7.14` 或同等的 6.7.14。若正式環境還停在更舊的版本，先依官方升級步驟升到 6.7.14，確認原本的帳務正常，再換成下面的自訂映像。不要從舊版直接跳到這個 fork。
2. CPU 架構。在 NAS shell 執行 `uname -m`。`x86_64` 使用 `linux/amd64`，`aarch64` 使用 `linux/arm64`。建置時的 `--platform` 必須和這台機器一致。

## 建置有明確 tag 的映像

在這份原始碼的根目錄建置。不要在 repo 根目錄找一個不存在的官方 Dockerfile 直接 build。

```bash
export IMAGE=ghcr.io/OWNER/firefly-iii
export TAG=6.7.14-expense-share.1
export PLATFORM=linux/amd64

docker buildx build \
  --platform "${PLATFORM}" \
  --file docker/Dockerfile \
  --build-arg FIREFLY_III_VERSION="${TAG}" \
  --tag "${IMAGE}:${TAG}" \
  --load \
  .
```

`docker/Dockerfile` 以 `fireflyiii/base:latest` 為底，把這份 6.7.14 原始碼與 `docker/entrypoint.sh` 放進去，再在映像裡執行 `composer install --no-dev`。基底映像負責 PHP 擴充與 nginx。

本機確認 tag：

```bash
docker image inspect "${IMAGE}:${TAG}" --format '{{.Os}}/{{.Architecture}} {{index .Config.Labels "org.opencontainers.image.version"}}'
```

## 上傳到 GHCR 或 Docker Hub

不要把密碼或 token 寫進 repo、compose 或這份文件。登入時用本機的 credential helper 或一次性提示。

GHCR：

```bash
echo "$GHCR_TOKEN" | docker login ghcr.io -u OWNER --password-stdin
docker push "${IMAGE}:${TAG}"
```

Docker Hub 把 `IMAGE` 改成 `docker.io/OWNER/firefly-iii`，同樣 `docker login` 後 `docker push`。TrueNAS 若要拉私有映像，在 Apps 的 image pull secret 或自訂 app 的 registry 認證裡設定，不要把 token 放進 Firefly 的環境變數。

## TrueNAS 改用自訂映像

沿用現有的資料庫、上傳目錄、環境變數和 `APP_KEY`。只換 Firefly 應用程式容器的映像與 tag。

需要保持不變的項目：

- `APP_KEY`，或既有的 `APP_KEY_FILE`。容器啟動時若兩者都是空的，entrypoint 會直接退出，不會產生新 key。換一把 key 會讓既有加密資料無法讀取。
- `DB_CONNECTION`、`DB_HOST`、`DB_PORT`、`DB_DATABASE`、`DB_USERNAME`、`DB_PASSWORD`。
- 上傳檔案 volume。官方路徑是 `/var/www/html/storage/upload`。
- `TZ`、`APP_URL`、`TRUSTED_PROXIES` 以及其他原本就有的設定。
- 資料庫容器或外部 MariaDB／MySQL／PostgreSQL 本身不要重建，也不要清掉它的 data volume。

在 TrueNAS SCALE 的自訂 App 或既有 compose 裡，把 Firefly 服務的 `image` 從 `fireflyiii/core:version-6.7.14` 改成 `ghcr.io/OWNER/firefly-iii:6.7.14-expense-share.1`。volume、env 與 port 維持原樣，然後重新啟動這個 App。

## Migration 怎麼跑

`docker/entrypoint.sh` 會在 nginx 開始前執行：

```bash
php artisan migrate --force --no-interaction
php artisan firefly-iii:upgrade-database --force --no-interaction
```

這次的 migration 只新增 `expense_share_invitations`、`expense_share_grants` 和 `expense_shares`。它不會改既有帳戶或交易的 `user_id`／`user_group_id`。

也可以在容器起來之後手動再跑一次，已經執行過的 migration 會被跳過：

```bash
docker exec FIREFLY_CONTAINER php artisan migrate --force --no-interaction
```

啟動日誌要看到 migrate 與 upgrade-database 成功。若 migrate 失敗，容器會退出，這時不要繼續寫入，直接做下面的回復。

OAuth 的 `storage/oauth-private.key` 若沒有放在持久 volume，換映像後 Passport 可能產生新的金鑰，既有 Personal Access Token 會失效，需要重新發行。這不會更換 `APP_KEY`。

## 更新前備份

在停下舊容器、改映像之前做：

1. 備份資料庫。MariaDB／MySQL 例子（在資料庫主機上執行，不要把密碼寫進 repo）：

   ```bash
   mysqldump --single-transaction --routines --triggers \
     -h DB_HOST -u DB_USERNAME -p DB_DATABASE > firefly-6.7.14-before-expense-share.sql
   ```

   PostgreSQL 用 `pg_dump`。把 dump 存到 NAS 上 Firefly 容器以外的資料集。

2. 複製上傳檔案 volume，例如 `/var/www/html/storage/upload` 對應的 host path。

3. 抄下目前的映像 tag、compose／App 設定，但不要把 `APP_KEY`、資料庫密碼或 token 貼到票證或 git。

確認 dump 檔不是 0 byte，而且裡面有 `accounts` 與 `transaction_journals`。

## 回復

這次有 schema 變更。只把映像換回 `fireflyiii/core:version-6.7.14` **不能**當作回復。新表裡若已經有分擔紀錄，舊程式不認識這些表；migrate 若跑到一半，schema 也可能不一致。

回復步驟：

1. 停止自訂映像的 Firefly 容器。不要刪資料庫 volume。
2. 用更新前的 dump 還原資料庫。還原會回到沒有這三張新表、也沒有這次分擔交易的狀態。
3. 若上傳目錄在更新後有變動，用備份覆蓋回去。
4. 把 App 的 image 指回原來的 `fireflyiii/core:version-6.7.14`，保留原來的 `APP_KEY` 與資料庫設定。
5. 啟動後確認舊版可以登入，並且抽查原本的帳戶與交易。

不要在正式 NAS 上用這份文件以外的實驗指令改資料。發布映像之前，先在另一個非正式資料庫把 migrate 跑過一次。
