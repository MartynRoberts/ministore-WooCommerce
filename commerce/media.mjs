import { mkdirSync, readFileSync, existsSync, writeFileSync } from "node:fs";
import { createHash } from "node:crypto";

export const filename = url => createHash("sha256").update(url).digest("hex") + ".webp";

export async function download(urls) {
  const { default: sharp } = await import("sharp");
  const dir = "commerce/cli/media/";
  mkdirSync(dir, { recursive: true });
  const queue = [...urls];
  const failures = [];
  async function worker() {
    while (queue.length) {
      const url = queue.shift();
      if (!url.startsWith("https://cdn.dummyjson.com/product-images/")) throw Error(url);
      const path = dir + filename(url);
      for (let attempt = 1; attempt <= 3; attempt++) {
        try {
          let bytes;
          if (attempt === 1 && existsSync(path)) {
            bytes = readFileSync(path);
          } else {
            const response = await fetch(url, { redirect: "error", signal: AbortSignal.timeout(20000) });
            if (!response.ok) throw Error(String(response.status));
            bytes = await response.bytes();
          }
          const info = await sharp(bytes).metadata();
          if (info.format !== "webp" || !info.width || !info.height) throw Error("Expected WebP");
          if (attempt > 1 || !existsSync(path)) writeFileSync(path, bytes);
          break;
        } catch (error) {
          if (attempt === 3) failures.push({ url, error: error.message });
          else await new Promise(resolve => setTimeout(resolve, 500 * attempt));
        }
      }
    }
  }
  await Promise.all(Array.from({ length: 6 }, worker));
  if (failures.length) {
    console.error(failures);
    throw Error(failures.length + " downloads failed. Rerun to retry.");
  }
}
