import { spawnSync } from "node:child_process";

const env = {
  ...process.env,
  DATABASE_URL: "",
  MINISTORE_DB_PATH: ".data/commerce/test.sqlite",
  NEXT_PUBLIC_SITE_URL: "http://localhost:3000",
  NEXT_PUBLIC_UMAMI_WEBSITE_ID: "",
  NEXT_TELEMETRY_DISABLED: "1",
  STORYBOOK_DISABLE_TELEMETRY: "1",
};

// Use npm's own CLI on Windows too, without invoking a shell.
for (const args of [
  ...["commerce:verify", "lint", "test:ci", "test:storybook", "build"].map(
    name => [process.env.npm_execpath, "run", name],
  ),
  ["tests/home.mjs"],
  ["tests/baseline.mjs"],
  ["tests/baseline.mjs", "--purchase"],
]) {
  console.log("Running", ...args.slice(args[0] === process.env.npm_execpath ? 1 : 0));
  const result = spawnSync(process.execPath, args, { env, stdio: "inherit" });
  if (result.error) throw result.error;
  if (result.status !== 0) process.exit(result.status ?? 1);
}
