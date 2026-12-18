local out = {}
local cursor = '0'
repeat
  local r = redis.call('SCAN', cursor, 'MATCH', 'mathcenter:*', 'COUNT', 1000)
  cursor = r[1]
  for _, k in ipairs(r[2]) do
    local t = redis.call('PTTL', k)
    if t > 0 and t < 120000 then
      table.insert(out, k .. '|ttl=' .. t .. '|val=' .. tostring(redis.call('GET', k)))
    end
  end
until cursor == '0'
return out
