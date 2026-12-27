# Quick start

Install Cacti Doctor from a release and run the first report. You need a working
Cacti 1.2.20 or newer. See [Requirements](../README.md#requirements) for the PHP
versions each Cacti version needs.

## 1. Download and check the release

Download `doctor-VERSION.tar.gz` and `SHA256SUMS` from the
[latest release](https://github.com/somethingwithproof/plugin_doctor/releases/latest)
into the same folder, then check the archive:

```console
sha256sum --ignore-missing -c SHA256SUMS
```

The archive must be reported as `OK`. On macOS, use `shasum -a 256` in place of
`sha256sum`.

## 2. Install and enable

Replace `/path/to/cacti` with your Cacti folder:

```console
tar xzf doctor-VERSION.tar.gz -C /path/to/cacti/plugins
cd /path/to/cacti
php cli/plugin_manage.php --plugin=doctor --install --enable
```

If your Cacti version has no `cli/plugin_manage.php`, install and enable
**Cacti Doctor** under **Configuration > Plugins** instead.

## 3. Run the first report

Run this from the Cacti folder as the Cacti poller user, not as root:

```console
php plugins/doctor/cli/doctor.php
```

Each line shows one check as `PASS`, `WARN` or `FAIL`, with what Doctor found.
Checks added by other plugins can also show `INFO`:

```text
PASS  [Cacti] Supported Cacti version - Detected 1.2.31; Doctor requires Cacti 1.2.20 or newer.
```

The command exits with `1` when any check fails. That means Doctor found a
problem, not that Doctor itself broke. Running a report changes nothing in
Cacti.

## 4. Open the web page

Give your user the **Doctor Operator** or **Doctor Administrator** permission
under Cacti's user or group permissions, then open **Utilities > Cacti Doctor**
and select **Run diagnostic checks**. The page has no report until you do.
A **Doctor Viewer** sees only the results of scheduled checks.
[Access levels](../README.md#access-levels) explains the three permissions.

## Next steps

- [Run checks on a schedule and get alerts](../README.md#scheduled-checks-and-alerts)
- [Connect Nagios, Icinga or Prometheus](../README.md#monitoring-integration)
- [See the roadmap](releasing.md#roadmap)
