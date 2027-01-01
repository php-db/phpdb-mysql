# PDO MySQL Driver Options

Reference for the `driver_options` connection parameter used by `PhpDb\Mysql\Pdo\Connection`.

Verified against PHP 8.5.12 (pdo_mysql with mysqlnd 8.5.12) and the PHP 8.5 `ext/pdo_mysql/mysql_driver.c` implementation. Option constants and availability can vary by PHP version and whether PDO MySQL is built against mysqlnd or libmysqlclient.

## How this package consumes `driver_options`

`Pdo\Connection::connect()` merges `driver_options` into the options array passed to `new PDO($dsn, $username, $password, $options)`. Unrecognized connection parameter keys are also appended to that options array; recognized connection parameters (`dsn`, `user`, `password`, `host`, `port`, `charset`, `dbname`, `unix_socket`, `version`) are consumed separately.

The package forces `PDO::ATTR_ERRMODE` to `PDO::ERRMODE_EXCEPTION` immediately after constructing PDO, so an `ATTR_ERRMODE` value in `driver_options` is effectively overwritten.

## Valid PDO MySQL connection options

### MySQL driver-specific options

| Constant | Value | Expected type | Notes |
|---|---:|---|---|
| `PDO::MYSQL_ATTR_USE_BUFFERED_QUERY` | 1000 | `bool` | Use buffered queries. Defaults to enabled. |
| `PDO::MYSQL_ATTR_LOCAL_INFILE` | 1001 | `bool` | Enable `LOAD LOCAL INFILE`. |
| `PDO::MYSQL_ATTR_INIT_COMMAND` | 1002 | `string` | SQL command executed on connect. |
| `PDO::MYSQL_ATTR_COMPRESS` | 1003 | `bool` | Compress the client/server protocol. |
| `PDO::MYSQL_ATTR_FOUND_ROWS` | 1004 | `bool` | Return found rows rather than affected rows. |
| `PDO::MYSQL_ATTR_IGNORE_SPACE` | 1005 | `bool` | Ignore spaces after function names. |
| `PDO::MYSQL_ATTR_SSL_KEY` | 1006 | `string` | Path to the SSL private key. |
| `PDO::MYSQL_ATTR_SSL_CERT` | 1007 | `string` | Path to the SSL certificate. |
| `PDO::MYSQL_ATTR_SSL_CA` | 1008 | `string` | Path to the SSL certificate authority file. |
| `PDO::MYSQL_ATTR_SSL_CAPATH` | 1009 | `string` | Path to a directory containing trusted SSL CA certificates. |
| `PDO::MYSQL_ATTR_SSL_CIPHER` | 1010 | `string` | SSL cipher list. |
| `PDO::MYSQL_ATTR_SERVER_PUBLIC_KEY` | 1011 | `string` | RSA public key for SHA-256 authentication. |
| `PDO::MYSQL_ATTR_MULTI_STATEMENTS` | 1012 | `bool` | Permit multiple statements in one query. Defaults to enabled. |
| `PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT` | 1013 | `bool` | Verify the server certificate. |
| `PDO::MYSQL_ATTR_LOCAL_INFILE_DIRECTORY` | 1014 | `string` | Directory allowed for `LOAD DATA LOCAL INFILE`. |
| `PDO::MYSQL_ATTR_DIRECT_QUERY` | 20 | `bool` | Legacy alias with the same numeric value as `PDO::ATTR_EMULATE_PREPARES`; prefer `PDO::ATTR_EMULATE_PREPARES`. |
| `PDO::ATTR_EMULATE_PREPARES` | 20 | `bool` | Use emulated prepared statements instead of native prepares. |

On PHP versions that define `Pdo\Mysql`, the namespaced constants such as `Pdo\Mysql::ATTR_SSL_CA` are aliases of the corresponding `PDO::MYSQL_ATTR_*` constants and have the same values.

### PDO common options accepted by MySQL

| Constant | Value | Expected type | Notes |
|---|---:|---|---|
| `PDO::ATTR_AUTOCOMMIT` | 0 | `bool` | Enable or disable autocommit. |
| `PDO::ATTR_TIMEOUT` | 2 | `int` | Connection timeout in seconds; pdo_mysql defaults this to 30. |
| `PDO::ATTR_ERRMODE` | 3 | `int` | One of `PDO::ERRMODE_*`; this package overwrites it to `PDO::ERRMODE_EXCEPTION`. |
| `PDO::ATTR_CASE` | 8 | `int` | One of `PDO::CASE_LOWER`, `PDO::CASE_NATURAL`, `PDO::CASE_UPPER`. |
| `PDO::ATTR_ORACLE_NULLS` | 11 | `int` | One of `PDO::NULL_NATURAL`, `PDO::NULL_EMPTY_STRING`, `PDO::NULL_TO_STRING`. |
| `PDO::ATTR_PERSISTENT` | 12 | `bool` | Use a persistent connection. |
| `PDO::ATTR_STATEMENT_CLASS` | 13 | `array{class-string, array}` | Custom statement class and constructor arguments. Not allowed with persistent connections. |
| `PDO::ATTR_FETCH_TABLE_NAMES` | 14 | `bool` | Prefix result column names with table names. |
| `PDO::ATTR_STRINGIFY_FETCHES` | 17 | `bool` | Return all fetched values as strings. With mysqlnd, false enables native int/float fetching. |
| `PDO::ATTR_DEFAULT_FETCH_MODE` | 19 | `int` | One of `PDO::FETCH_*`. |
| `PDO::ATTR_DEFAULT_STR_PARAM` | 21 | `int` | `PDO::PARAM_STR_NATL` or `PDO::PARAM_STR_CHAR`; pdo_mysql tests for `PDO::PARAM_STR_NATL`. |

### Options available only with libmysqlclient builds

These are compiled out in mysqlnd builds and their constants may be undefined:

| Constant | Expected type | Notes |
|---|---|---|
| `PDO::MYSQL_ATTR_MAX_BUFFER_SIZE` | `int` | Maximum buffer size. |
| `PDO::MYSQL_ATTR_READ_DEFAULT_FILE` | `string` | Read options from the specified option file. |
| `PDO::MYSQL_ATTR_READ_DEFAULT_GROUP` | `string` | Read options from the named group. |

## PDO attributes that are not valid connection constructor options

- Read-only attributes: `PDO::ATTR_CLIENT_VERSION` (5), `PDO::ATTR_SERVER_VERSION` (4), `PDO::ATTR_SERVER_INFO` (6), `PDO::ATTR_CONNECTION_STATUS` (7), `PDO::ATTR_DRIVER_NAME` (16).
- Statement/cursor-only or driver-specific attributes not handled as connection options by pdo_mysql: `PDO::ATTR_FETCH_CATALOG_NAMES` (15), `PDO::ATTR_CURSOR` (10), `PDO::ATTR_CURSOR_NAME` (9), `PDO::ATTR_PREFETCH` (1), `PDO::ATTR_MAX_COLUMN_LEN` (18).

## Typing summary

- Option keys are integer PDO class constants, not strings.
- Driver-specific boolean options accept boolean values; integer timeout/buffer options expect `int`; SSL paths, init commands and public keys expect `string`.
- PDO common options include `int` enums, `bool` flags, `string` paths/commands, and `array` for `PDO::ATTR_STATEMENT_CLASS`.
