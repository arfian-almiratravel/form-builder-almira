/**
 * Pilih warna teks putih atau gelap yang kontras terhadap warna latar hex.
 */
export function contrastTextColor(hex: string | undefined): string {
    if (!hex || !/^#[0-9a-fA-F]{6}$/.test(hex)) {
        return '#ffffff';
    }

    const toLinear = (channel: number): number => {
        const normalized = channel / 255;

        return normalized <= 0.03928
            ? normalized / 12.92
            : ((normalized + 0.055) / 1.055) ** 2.4;
    };

    const r = toLinear(Number.parseInt(hex.slice(1, 3), 16));
    const g = toLinear(Number.parseInt(hex.slice(3, 5), 16));
    const b = toLinear(Number.parseInt(hex.slice(5, 7), 16));
    const luminance = 0.2126 * r + 0.7152 * g + 0.0722 * b;
    const whiteContrast = 1.05 / (luminance + 0.05);
    const darkContrast = (luminance + 0.05) / (0.012 + 0.05);

    return whiteContrast >= darkContrast ? '#ffffff' : '#111827';
}
