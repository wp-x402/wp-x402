# Releases

Sites update the plugin from this repo's **GitHub releases**, not from WordPress.org. `GitHubUpdateChecker` checks for new releases in the admin and on cron.

## Publish a release

1. Bump the version in both places in `wp-x402.php`, which must match:
   - the `Version:` header
   - `const VERSION`
2. Merge the change to `main`.
3. Create a GitHub release with a tag that matches the version, such as `1.0.0`. Tick **Set as a pre-release** for testing versions like `0.9.0`.
4. Publishing the release runs **Publish** (`.github/workflows/publish.yml`). It builds `wp-x402.zip`, with production dependencies and no development files, and attaches it to the release. It fails if the tag isn't the version in the plugin's header.
5. Check that the release has `wp-x402.zip` attached, and that a test site offers the update.

## Version numbers

- Use [semantic versioning](https://semver.org/).
- Releases before `1.0.0` are for testnet. `1.0.0` is the first release meant for mainnet.
