# Upgrade guide for 2.x

## Notable changes

* The template now runs on upstream [`laravel/envoy`](https://github.com/laravel/envoy) instead of the
  `exolnet/envoy` fork, with its own command: `exolnet-envoy`.
* `exolnet-envoy` loads this template first, then the project's `Envoy.blade.php` (if any), so the project's tasks
  still override the template's. `run --conf=<file>` loads that file of the current directory instead, as in 1.x,
  and stops if it doesn't exist. Give it with `=`, since `--conf <file>` can't reach the template.
* A project's override of a task that the template runs with `@run` (`deploy:link:dirs`, `deploy:link:files`,
  `deploy:copy:dirs`, `deploy:copy:files`) now takes effect in `deploy:link` and `deploy:copy`. In 1.x it was ignored
  there, because the template's `@run` subtasks were expanded before the project's overrides were defined. Check
  such overrides before upgrading. `laravel/envoy` expands `@run` at the end of every file it loads, including the
  project's own `@import`s, so define these overrides before any `@import` line of the project's file, or in the
  imported file: defined after one, they are still ignored.
* The project's `Envoy.blade.php` is optional and only needs the tasks it overrides or adds. Its
  `@import('exolnet/laravel-envoy')` line is ignored and can be removed.
* `exolnet-envoy tasks` also accepts `--env`, for projects without a default environment.
* `exolnet-envoy ssh [--env=…]` connects to the environment's server with the same `ssh` command as 1.x
  (`ssh -A -o LogLevel=error [ssh_options] user@host`, or `ssh localhost`, with no `cd`). It is upstream's `ssh`
  command, loading this template and the project's `Envoy.blade.php` like `run` does, so it accepts the same options
  (`--ssh_user=…`, `--ssh_host=…`, given with `=`) and honours a project's own `@servers`. Upstream's server name
  argument and `--user` are ignored after such an option; use `--ssh_user=…` instead.
* PHP 8.3 and Laravel components 12 or 13 are required.

## Global install (sysadmins and CI)

`exolnet/laravel-envoy` 2.x replaces `exolnet/envoy`. Remove the fork, then require 2.x:

```bash
composer global remove exolnet/envoy
composer global require exolnet/laravel-envoy:^2
```

This installs `laravel/envoy` too. Use `exolnet-envoy` instead of `envoy`:

```bash
exolnet-envoy run deploy --env=production --commit=abcdef
```

The `envoy` command installed by `laravel/envoy` is upstream's own: it doesn't load this template unless you give
it `--path`, so don't use it for deployments.

### Keep typing `envoy` (optional)

To keep the habit of typing `envoy run deploy` or `envoy ssh --env=preprod`, add an alias to your shell profile:

```bash
alias envoy=exolnet-envoy
```

Downside: the alias hides the real `envoy` command, so projects that use Laravel Envoy without this template would
also run `exolnet-envoy`, which loads this template and expects a `config/deploy.php`. Type `command envoy` (or
remove the alias) to run upstream's `envoy` in those projects. Scripts and CI don't see interactive aliases, so they
must call `exolnet-envoy`.

## Project install

A project that requires this package itself updates its constraint and runs `vendor/bin/exolnet-envoy`:

```bash
composer require --dev exolnet/laravel-envoy:^2
vendor/bin/exolnet-envoy run deploy --commit=abcdef
```

If the project also required `exolnet/envoy`, remove it.

## `Envoy.blade.php`

### Required

These changes are needed only if the project's `Envoy.blade.php`, or a file it imports, uses what they describe.

1. In `@finished` and `@success` blocks, use `$__task` instead of `$task`. Upstream passes only the exit code to
   `@finished` and nothing to `@success`, so `$task` is null there. `@error`, `@before` and `@after` still receive
   `$task`.
2. Don't rely on `$exitCode` in `@finished`: with upstream it is `null`, where 1.x passed `0` after a successful run.
   Upstream returns no exit code for a successful task, and its compiler sets `$exitCode` to `null` in a file that
   uses it. With this template, a failed task stops in `@error`, so `@finished` only runs after a successful run.
3. Variables set in a file imported with `@import` no longer reach the importing file: upstream's `@import` returns
   none. Set them in the importing file itself, or move them to a plain PHP file loaded with `@include`, which runs
   in the same scope:

    ```blade
    @include('deploy/setup.php')

    @task('deploy:publish')
        cd "{{ $customPath }}"
    @endtask
    ```

    Variables still flow the other way: an imported file sees the importing file's variables, and the project's
    file sees all of this template's (`$releasePath`, `$environment`, …).
4. Options on a story (`@story` or `@macro`) now override the same options on its tasks: `on`, `as`, `parallel` and
   `confirm`. In 1.x the task's options won, and since every task gets `on` (all servers) and `as` by default, a
   story's `on` and `as` had no effect. For example, a story with `['on' => 'web']` now runs a task declared with
   `['on' => 'local']` on the server. Remove story options that conflict with their tasks, or split the story.
5. Tasks run on a local host (`ssh_host` set to `localhost`, `local` or `127.0.0.1`, as preview environments do) now
   run with `/bin/sh` instead of `bash`, and without `set -e` (see below). `/bin/sh` is `dash` on Debian and Ubuntu,
   and `bash` in POSIX mode on macOS, so bash-only syntax such as `[[ … ]]` or `${value^^}` fails or behaves
   differently there; a failing `[[ … ]]` test is false, so its `if` branch is silently skipped. Use POSIX syntax
   (`[ … ]`), or run the commands with `bash` explicitly:

    ```blade
    @task('deploy:publish')
        bash -se <<'BASH'
        if [[ $(php artisan tinker --execute="echo App\Models\User::count()") -eq 0 ]]; then
            php artisan db:seed
        fi
    BASH
    @endtask
    ```

    Remote tasks still run with `bash -se`, as in 1.x.
6. Variables that the template reads when it loads, such as `$configFile` (a configuration file other than
   `config/deploy.php`), can no longer be set in the project's `@setup`: the template reads its configuration before
   the project's file is loaded. Move the configuration to `config/deploy.php`, or pass the value as an option to
   `run` and `ssh`, for example `exolnet-envoy run deploy --configFile=deploy/other.php` (`tasks` doesn't accept it).

### Optional

1. Remove the `@import('exolnet/laravel-envoy')` line. It is ignored, like an import of the template by its path
   (`@import('vendor/exolnet/laravel-envoy/Envoy.blade.php')`).
2. Remove the file if it overrides nothing.

### Load order

The project's file is loaded after the template, so code that ran before the `@import` line in 1.x now runs after
the template's `@setup` (see [Required](#required), item 6). The project's `@error` handlers, wherever they are in
its file, run before the template's, which throws; in 1.x only those placed before the `@import` line ran.

### `@servers`

The template's tasks run on the server named `web`. `laravel/envoy` records a task's servers when the task is
defined, and `@servers` replaces the whole list, so a project that declares its own `@servers` must keep `web`, or
the template's tasks fail with `Server [web] is not defined.` (as in 1.x when `@servers` came after the `@import`
line):

```blade
@servers(['web' => $serverString, 'app' => 'deploy@app.example.com'])
```

With more than one server, give `ssh` the server's name before any other option: `exolnet-envoy ssh web --env=…`.

## Features of `exolnet/envoy` that are gone

* Ansible-like output (`TASK [name] ****` and `FINISHED ****` headers). Output lines are now prefixed with the host,
  as upstream does, and leading spaces are trimmed.
* The versions line now comes from `exolnet-envoy` (`exolnet/laravel-envoy x.y.z, laravel/envoy x.y.z`, on standard
  error) instead of `@version()`.
* `bash -se` for tasks run on a local host (`ssh_host` set to `localhost`, `local` or `127.0.0.1`, as preview
  environments do). Upstream runs those scripts with `/bin/sh` and without `set -e`, so a failing command no longer
  stops the task (the task fails only if its last command fails), and bash-only syntax may fail. Remote tasks still
  run with `bash -se`. See [Required](#required) above.
* Variables set in a file imported with `@import` reaching the importing file, `$task` in `@finished` and
  `@success`, `$exitCode` in `@finished`, and task options taking precedence over story options. See
  [Required](#required) above.

Option values containing `=` (for example `--dotenv_vars="APP_KEY=base64:..."`) still work: upstream splits options
on the first `=` too.
