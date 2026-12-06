-- =============================================================================
-- PHASE 2: REAL USER SIMULATION — wrk Lua script for login, dashboard, api
-- Usage: wrk -t4 -c100 -d30s -s deployment/performance-push/real-user-scenarios.lua http://localhost
-- =============================================================================

local counter = 0
local urls = {
  "/ping",
  "/login",
  "/api/health",
  "/health",
}

function request()
  counter = counter + 1
  local path = urls[(counter % #urls) + 1]
  return wrk.format("GET", path)
end

-- Optional: POST /login (comment out request() and use setup/init/done for more control)
-- function request()
--   return wrk.format("POST", "/login", nil, "email=user@example.com&password=secret")
-- end
