-- Runs once, on first start of an empty data volume.
CREATE DATABASE IF NOT EXISTS suki_test;
GRANT ALL PRIVILEGES ON suki_test.* TO 'suki'@'%';
