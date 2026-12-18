
# Webapp development

The webapp uses GitHub Packages for `@michemayer` dependencies. Configure npm authentication for `npm.pkg.github.com` in the container's user-level npm configuration with a token authorized to read those packages; do not commit the token or bake it into the image.

Open a terminal for the `webapp` workspace folder and install dependencies:

```bash
npm ci
```

No live service is needed unless a test or development task explicitly requires it. Webapp API mocking is a separate task.
