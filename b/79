/**
 * تصغير صورة في المتصفح قبل الرفع: أطول ضلع 1600px، JPEG بجودة 0.82.
 * صورة جوال 4–8MB تصير ~200–400KB — رفع أسرع على إنترنت سوريا، والقطعة تبقى واضحة.
 * لو فشل التصغير (صيغة غير مدعومة مثل HEIC في بعض المتصفحات) تُرجع الصورة الأصلية.
 */
const MAX_SIDE = 1600;
const QUALITY = 0.82;

export async function compressImage(file: File): Promise<File> {
  if (!file.type.startsWith("image/") || file.type === "image/gif") return file;

  try {
    const bitmap = await createImageBitmap(file);
    const scale = Math.min(1, MAX_SIDE / Math.max(bitmap.width, bitmap.height));
    const w = Math.round(bitmap.width * scale);
    const h = Math.round(bitmap.height * scale);

    const canvas = document.createElement("canvas");
    canvas.width = w;
    canvas.height = h;
    const ctx = canvas.getContext("2d");
    if (!ctx) return file;
    ctx.fillStyle = "#fff"; // خلفية بيضاء للصور الشفافة (PNG)
    ctx.fillRect(0, 0, w, h);
    ctx.drawImage(bitmap, 0, 0, w, h);
    bitmap.close();

    const blob = await new Promise<Blob | null>((r) => canvas.toBlob(r, "image/jpeg", QUALITY));
    if (!blob || blob.size >= file.size) return file; // التصغير لم يفد

    const name = file.name.replace(/\.[^.]+$/, "") + ".jpg";
    return new File([blob], name, { type: "image/jpeg", lastModified: Date.now() });
  } catch {
    return file;
  }
}

/** يستبدل الملف داخل حقل الإدخال بنسخته المصغّرة — فيُرسل النموذج النسخة الصغيرة. */
export async function compressInputFile(input: HTMLInputElement): Promise<File | null> {
  const original = input.files?.[0];
  if (!original) return null;

  const small = await compressImage(original);
  if (small !== original) {
    const dt = new DataTransfer();
    dt.items.add(small);
    input.files = dt.files;
  }
  return small;
}
