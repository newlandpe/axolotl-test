# pmmp-test

PHPUnit integration tests that run inside a PocketMine-MP or Axolotl-PM server, against the same PHAR you release.

## Writing a test

```php
final class GreetingTest extends Newlandpe\PmmpTest\ServerTestCase {
    public function testGreeting(): void {
        $player = $this->join();
        $player->command('hello');
        $player->expectMessage('Hello');
    }
}
```

| Call | Behaviour |
| --- | --- |
| `join(?string $name = null)` | returns a spawned `TestPlayer` |
| `waitTicks(int $ticks)` | gives control back to the server |
| `waitUntil(callable $condition, int $timeout, string $what)` | polls every tick |
| `plugin()` | the plugin under test |
| `command()`, `chat()`, `quit()` | player actions |
| `expectMessage(string $part, int $timeout = 100)` | waits for a message after the previous match |
| `expectForm(string $title)` | returns a form with `click()` and `submit()` |
| `breakBlock()`, `interactBlock()`, `window()` | world interaction |

Only wait from test code, never from listeners or tasks. `sleep()` stops the whole server. All tests share one server, so they must not depend on their order.

Packets a plugin sends directly (scoreboards, boss bars) are not recorded.

## Configuration

`pmmp-test.yml`:

```yaml
server: axolotl-pm/PocketMine-MP@5.53.0
tests: tests
timeout: 120
services:
  database:
    command: ["${DATABASE_BIN}", start]
    workdir: "${RUN_DIR}/database"
    copy:
      tests/fixtures/database.toml: database.toml
    ready_log: "listening"
    ready_timeout: 60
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
