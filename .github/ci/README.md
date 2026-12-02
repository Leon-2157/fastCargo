# FastCargo release baseline

These files record exceptions from the approved release snapshot `0116001`.

- The repository guard checks changed source files against 300 lines or the recorded ceiling for that path. The baseline also covers three long tests that the previous guard treated as exempt.
- The PayG baseline allows the recorded legacy lines at their existing paths and multiplicities.
- The Pint baseline allows a reported style issue only while the file matches its recorded SHA-256. A changed file with a style issue fails the check.

Remove an exception when its file or legacy support is cleaned up. Review any proposed increase as a CI policy change. Build, runtime tests, and deploy preflight still run as separate checks.

Run from the repo root:

```sh
bash scripts/ci/ci-guardrails.sh origin/main HEAD
php .github/ci/check-pint.php
```
