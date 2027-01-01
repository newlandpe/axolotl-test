# <img src=".github/logo.png" align="right" width="128" alt="Axolotl Test Runner logo">Axolotl Test Runner [![Test](https://github.com/newlandpe/axolotl-test/actions/workflows/test.yml/badge.svg)](https://github.com/newlandpe/axolotl-test/actions/workflows/test.yml)

PHPUnit integration tests that run inside a PocketMine-MP or Axolotl-PM server, against the same PHAR you release.

## Writing a test

```php
final class GreetingTest extends Newlandpe\AxolotlTest\ServerTestCase {
    public function testGreeting(): void {
        $player = $this->join();
        $player->command('hello');
        $player->expectMessage('Hello');
    }
}
```

| Call | Behaviour |
| --- | --- |
| `join(?string $name, string $ip, string $locale)` | returns a spawned `TestPlayer` |
| `expectJoinRefused(?string $name, string $ip, string $locale)` | returns the reason the player was turned away |
| `waitTicks()`, `waitUntil()` | give control back to the server |
| `expectLoggedError(string $part)` | allows, and requires, an error in the log |
| `plugin()` | the plugin under test |

On the player:

| Call | Behaviour |
| --- | --- |
| `command()`, `chat()`, `quit()` | input |
| `expectMessage()`, `expectForm()` | chat messages and forms (`click()`, `submit()`) |
| `expectTitle()`, `expectSubtitle()`, `expectActionBar()`, `expectPopup()`, `expectTip()`, `expectToast()`, `expectSound()` | screen and sound |
| `bossBars()`, `expectBossBar()`, `scoreboard()`, `expectScoreboardLine()` | boss bars and the sidebar |
| `disconnectReason()`, `expectDisconnect()` | kicks |
| `packets()`, `expectPacket()` | anything else the server sent |
| `breakBlock()`, `interactBlock()` | world interaction |
| `window()`, `clickSlot()`, `closeWindow()` | menus |
| `walkTo()`, `jumpInPlace()`, `fall()` | movement |

Only wait from test code, never from listeners or tasks. `sleep()` stops the whole server.

A test fails if anything logs an error, critical, alert or emergency while it runs.

### Limits of the simulation

- There is no client. Movement applies block collisions, gravity and stepping up, but no swimming, climbing or knockback.
- The server ignores damage to a player for three seconds after joining.
- Joining skips the network handshake, so duplicate-login handling is not exercised.
- `clickSlot()` swaps a slot with the cursor. Shift-clicks and drags are not simulated, and menu libraries that wait for a client reply to open a window are untested.

## Configuration

`pmmp-test.yml`:

```yaml
server: axolotl-pm/PocketMine-MP@5.53.0
tests: tests
timeout: 120        # seconds per server run
test_timeout: 60    # seconds per test
plugins:            # other PHARs to load beside the one under test
  - build/Economy.phar
isolation: run      # "file" gives every *Test.php its own server, data and services
services:
  database:
    command: ["${DATABASE_BIN}", start]
    workdir: "${RUN_DIR}/database"
    copy:
      tests/fixtures/database.toml: database.toml
    ready_log: "listening"
    ready_timeout: 60
```

To check what survives a restart, list phases instead of `tests`. The server is restarted between them and keeps its data:

```yaml
phases:
  - tests/before-restart
  - tests/after-restart
```

## Running

```sh
pmmp-test run --phar build/Plugin.phar --phpunit phpunit-9.6.phar [--server owner/repo@version] [--filter name] [--log-junit file]
```

`--phpunit` can also be set with `PMMP_TEST_PHPUNIT`. Run the CLI with the PocketMine PHP binary. Exit codes: `0` passed, `1` failed, `2` a service or the server could not start.

## GitHub Actions

```yaml
- uses: newlandpe/pmmp-test@v1
  with:
    phar: build/Plugin.phar
```

## Contributing

Contributions are welcome and appreciated! Here's how you can contribute:

1. Fork the project
2. Create your feature branch (`git checkout -b feature/AmazingFeature`)
3. Commit your changes (`git commit -m 'Add some AmazingFeature'`)
4. Push to the branch (`git push origin feature/AmazingFeature`)
5. Open a Pull Request

Please make sure to update tests as appropriate and adhere to the existing coding style.

## License

This project is licensed under the CSSM Unlimited License v2.0 (CSSM-ULv2). See the [LICENSE](LICENSE) file for details.
