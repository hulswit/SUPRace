// e2e testy: vlastní server php -S nad public/ s čistou složkou dat (.e2e-data), Chrome z CHROME_PATH.
const { defineConfig } = require('@playwright/test');
const PORT = 8121;
module.exports = defineConfig({
  testDir: 'tests/e2e',
  testMatch: /.*\.spec\.cjs$/,
  timeout: 60000,
  workers: 1,
  use: {
    baseURL: `http://127.0.0.1:${PORT}/`,
    launchOptions: process.env.CHROME_PATH ? { executablePath: process.env.CHROME_PATH } : {},
  },
  webServer: {
    command: `rm -rf .e2e-data && mkdir .e2e-data && SUP_DATA_DIR=$PWD/.e2e-data SUP_OLD_DEFAULTS=1 php -S 127.0.0.1:${PORT} -t public public/router.php`,
    url: `http://127.0.0.1:${PORT}/api.php`,
    reuseExistingServer: false,
    timeout: 20000,
  },
});
