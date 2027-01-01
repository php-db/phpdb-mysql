# MySQLi Driver Options

Reference for the `driver_options` connection parameter used by `PhpDb\Mysql\Connection`.

Verified against PHP 8.5.12 (mysqlnd 8.5.12) and the PHP 8.5 `ext/mysqli/mysqli_api.c` implementation. Option constants and availability can vary by PHP version and whether mysqli is built against mysqlnd or libmysqlclient.

## How this package consumes `driver_options`

`Connection::connect()` reads `$connectionParameters['driver_options']` as an array of option => value pairs:

- Integer keys are treated as `mysqli` option constants.
- String keys are uppercased and resolved with `defined()` and `constant()`. Unknown string keys are skipped.
- Each resolved option/value pair is passed to `mysqli::options()` on the connection before `real_connect()`.
- `mysqli::options()` expects the option as an `int` and the value as `int|string`. Values for `IS_LONG` options are coerced to `int` by ext/mysqli; values for `IS_STRING` options are coerced to `string`.
- The return value of `mysqli::options()` is currently not checked.
- `MYSQLI_CLIENT_SSL_DONT_VERIFY_SERVER_CERT` is also checked separately as a flag when `use_ssl` is enabled and no socket is used. It is a `real_connect()` flag, not a valid `mysqli::options()` option.

## Valid `mysqli::options()` options

| Constant | Value | Expected type | Notes |
|---|---:|---|---|
| `MYSQLI_OPT_CONNECT_TIMEOUT` | 0 | `int` | Connection timeout in seconds. |
| `MYSQLI_INIT_COMMAND` | 3 | `string` | SQL command executed on connect and reconnect. |
| `MYSQLI_READ_DEFAULT_FILE` | 4 | `string` | Read options from the specified option file instead of `my.cnf`. |
| `MYSQLI_READ_DEFAULT_GROUP` | 5 | `string` | Read options from the named group in `my.cnf` or the file given by `MYSQLI_READ_DEFAULT_FILE`. |
| `MYSQLI_SET_CHARSET_NAME` | 7 | `string` | Set the connection character set name. Prefer the package `charset` parameter when possible. |
| `MYSQLI_OPT_LOCAL_INFILE` | 8 | `int` | Enable/disable `LOAD LOCAL INFILE`; normally `0` or `1`. |
| `MYSQLI_OPT_READ_TIMEOUT` | 11 | `int` | Read timeout in seconds. |
| `MYSQLI_OPT_SSL_VERIFY_SERVER_CERT` | 21 | `int` | Verify the server certificate; normally `0` or `1`. |
| `MYSQLI_SERVER_PUBLIC_KEY` | 35 | `string` | RSA public key file for SHA-256 authentication. |
| `MYSQLI_OPT_CAN_HANDLE_EXPIRED_PASSWORDS` | 37 | `int` | Advertise support for expired passwords; normally `0` or `1`. |
| `MYSQLI_OPT_LOAD_DATA_LOCAL_DIR` | 43 | `string` | Directory allowed for `LOAD DATA LOCAL INFILE`. |
| `MYSQLI_OPT_INT_AND_FLOAT_NATIVE` | 201 | `int` | Return integer/float columns as native PHP types; normally `0` or `1`. |
| `MYSQLI_OPT_NET_CMD_BUFFER_SIZE` | 202 | `int` | Network command buffer size in bytes. |
| `MYSQLI_OPT_NET_READ_BUFFER_SIZE` | 203 | `int` | Network read buffer size in bytes. |

`MYSQLI_OPT_*` constants with a `0`/`1` meaning are still passed to `mysqli::options()` as integers; convert booleans to `int` when narrowing the value type.

## Connection flags that are not `mysqli::options()` options

These constants are `mysqli_real_connect()` flags, not valid `mysqli::options()` option identifiers:

| Constant | Value | Notes |
|---|---:|---|
| `MYSQLI_CLIENT_COMPRESS` | 32 | Use compression. |
| `MYSQLI_CLIENT_FOUND_ROWS` | 2 | Return found rows rather than affected rows. |
| `MYSQLI_CLIENT_IGNORE_SPACE` | 256 | Ignore spaces after function names. |
| `MYSQLI_CLIENT_INTERACTIVE` | 1024 | Interactive client mode. |
| `MYSQLI_CLIENT_NO_SCHEMA` | 16 | Do not allow `db.table` syntax. |
| `MYSQLI_CLIENT_SSL` | 2048 | Use SSL. This package sets it when `use_ssl` is enabled. |
| `MYSQLI_CLIENT_SSL_DONT_VERIFY_SERVER_CERT` | 64 | Disable server certificate verification. This package reads this key from `driver_options` when `use_ssl` is enabled. |
| `MYSQLI_CLIENT_SSL_VERIFY_SERVER_CERT` | 1073741824 | Verify server certificate. |
| `MYSQLI_CLIENT_CAN_HANDLE_EXPIRED_PASSWORDS` | 4194304 | Support expired-password authentication. |

`MYSQLI_CLIENT_SSL_DONT_VERIFY_SERVER_CERT` is therefore not a valid option to pass to `mysqli::options()`; passing it in the options loop results in an unsupported option there.

## Typing summary

- Option identifier: `int`.
- Option value: `int` for `IS_LONG` options and `string` for `IS_STRING` options.
- String option names resolve through `constant()` to `mixed`; only `int` results are valid option identifiers.
- Unknown option identifiers are not processed by ext/mysqli and `mysqli::options()` returns `false`.
