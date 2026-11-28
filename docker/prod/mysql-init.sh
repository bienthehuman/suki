#!/bin/bash
# Creates the two database roles on the first start of an empty volume.
# Same rules as DatabaseRoles::bootstrap(). Works whether the MySQL image's
# entrypoint sources this file or executes it.
MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql --protocol=socket -uroot <<SQL
CREATE USER 'suki_owner'@'%' IDENTIFIED BY '${OWNER_PASSWORD}';
CREATE USER 'suki_app'@'%' IDENTIFIED BY '${APP_PASSWORD}';
GRANT ALL PRIVILEGES ON \`suki\`.* TO 'suki_owner'@'%' WITH GRANT OPTION;
GRANT SELECT ON \`suki\`.* TO 'suki_app'@'%';
SQL
