-- Migrasi Pelacakan Asal User (IP, Lokasi & Info Perangkat/HP)
CREATE TABLE IF NOT EXISTS ip_geo_cache (
  ip_address VARCHAR(45) NOT NULL PRIMARY KEY,
  country VARCHAR(100) NOT NULL DEFAULT 'Unknown',
  region VARCHAR(100) NOT NULL DEFAULT 'Unknown',
  city VARCHAR(100) NOT NULL DEFAULT 'Unknown',
  isp VARCHAR(150) NOT NULL DEFAULT 'Unknown',
  latitude DECIMAL(10,7) NULL,
  longitude DECIMAL(10,7) NULL,
  is_proxy TINYINT(1) NOT NULL DEFAULT 0,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS user_access_logs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  action VARCHAR(50) NOT NULL,
  ip_address VARCHAR(45) NOT NULL,
  country VARCHAR(100) NOT NULL DEFAULT 'Unknown',
  region VARCHAR(100) NOT NULL DEFAULT 'Unknown',
  city VARCHAR(100) NOT NULL DEFAULT 'Unknown',
  isp VARCHAR(150) NOT NULL DEFAULT 'Unknown',
  latitude DECIMAL(10,7) NULL,
  longitude DECIMAL(10,7) NULL,
  device_type VARCHAR(30) NOT NULL DEFAULT 'Desktop',
  device_model VARCHAR(120) NOT NULL DEFAULT 'Unknown',
  os_name VARCHAR(80) NOT NULL DEFAULT 'Unknown',
  browser_name VARCHAR(80) NOT NULL DEFAULT 'Unknown',
  user_agent_raw TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_ual_user (user_id),
  INDEX idx_ual_ip (ip_address),
  INDEX idx_ual_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
