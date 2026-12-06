-- wrk Lua: mix lightweight authenticated API paths.
-- Usage:
--   1. Replace TOKEN below with a valid Sanctum plainTextToken (staging only).
--   2. wrk -t8 -c100 -d30s -s deployment/performance-push/wrk-sanctum-mix.lua "https://YOUR_HOST"
--
-- Note: CRM paths may return 403 if the user lacks ability, or 429 under throttle.

local TOKEN = "REPLACE_WITH_SANCTUM_PLAIN_TEXT_TOKEN"

local paths = {
  "/api/v1/auth/user",
  "/api/v1/crm/dashboard",
}

local i = 0

request = function()
  i = i + 1
  local path = paths[(i - 1) % #paths + 1]
  return wrk.format(
    "GET",
    path,
    {
      ["Authorization"] = "Bearer " .. TOKEN,
      ["Accept"] = "application/json",
    }
  )
end
