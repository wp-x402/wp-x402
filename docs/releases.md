# Releases

Sites update the plugin from this repo's **GitHub releases**, not from WordPress.org. `GitHubUpdateChecker` checks for new releases in the admin and on cron.

## Publish a release

1. On a branch named `release/<version>`, such as `release/1.0.0`, bump the version in both places in `wp-x402.php`, which must match:
   - the `Version:` header
   - `const VERSION`
2. Merge its pull request to `main`. That runs **Publish** (`.github/workflows/publish.yml`). It builds `wp-x402.zip`, with production dependencies and no development files, and publishes the GitHub release and its tag with generated notes and the zip. It fails before releasing anything if the branch's version isn't the one in the plugin's header.
3. Check that a test site offers the update.

A version with letters, such as `1.0.0-beta1`, becomes a pre-release.

You can also create a release by hand, with a tag that matches the version. **Publish** then adds the zip to it.

## Version numbers

- Use [semantic versioning](https://semver.org/).
- Releases before `1.0.0` are for testnet. `1.0.0` is the first release meant for mainnet.
