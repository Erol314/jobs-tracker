export const FILE_FIELD_CLASS = [
    'block w-full cursor-pointer rounded-md border border-dashed border-input',
    'bg-background/50 p-2 text-sm text-muted-foreground transition-colors',
    'hover:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50',
    'focus-visible:outline-none',
    'file:mr-3 file:cursor-pointer file:rounded-md file:border',
    'file:border-input file:bg-secondary file:px-3 file:py-1.5 file:text-sm',
    'file:font-medium file:text-secondary-foreground file:shadow-xs',
    'file:transition-colors hover:file:bg-accent',
    'hover:file:text-accent-foreground',
].join(' ');

export function formatBytes(bytes: number): string {
    if (bytes >= 1024 * 1024) {
        const mb = bytes / (1024 * 1024);
        return `${bytes % (1024 * 1024) === 0 ? mb : mb.toFixed(1)} MB`;
    }
    if (bytes >= 1024) {
        const kb = bytes / 1024;
        return `${bytes % 1024 === 0 ? kb : kb.toFixed(1)} KB`;
    }
    return `${bytes} B`;
}

export function effectiveUploadLimit(
    maxFileBytes: number,
    serverMaxBytes: number | null,
): number {
    return serverMaxBytes !== null && serverMaxBytes < maxFileBytes
        ? serverMaxBytes
        : maxFileBytes;
}

export function fileSizeError(
    picked: File | null,
    maxFileBytes: number,
    serverMaxBytes: number | null,
    hint = 'Try a smaller file.',
): string | null {
    if (!picked) {
        return null;
    }
    const limit = effectiveUploadLimit(maxFileBytes, serverMaxBytes);
    if (picked.size > limit) {
        return (
            `This file is ${formatBytes(picked.size)}, which is over ` +
            `the ${formatBytes(limit)} limit. ${hint}`
        );
    }
    return null;
}
