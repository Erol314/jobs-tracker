import { describe, expect, it } from 'vite-plus/test';
import {
    effectiveUploadLimit,
    fileSizeError,
    formatBytes,
} from './uploadLimit';

describe('uploadLimit', () => {
    it('formats byte sizes cleanly', () => {
        expect(formatBytes(512)).toBe('512 B');
        expect(formatBytes(1024)).toBe('1 KB');
        expect(formatBytes(1536)).toBe('1.5 KB');
        expect(formatBytes(2 * 1024 * 1024)).toBe('2 MB');
        expect(formatBytes(2560 * 1024)).toBe('2.5 MB');
    });

    it('uses the smaller of app limit and server limit', () => {
        const tenMb = 10 * 1024 * 1024;
        const eightMbMinusHeadroom = 8 * 1024 * 1024 - 128 * 1024;

        expect(effectiveUploadLimit(tenMb, null)).toBe(tenMb);
        expect(effectiveUploadLimit(tenMb, 12 * 1024 * 1024)).toBe(tenMb);
        expect(effectiveUploadLimit(tenMb, eightMbMinusHeadroom)).toBe(
            eightMbMinusHeadroom,
        );
    });

    it('returns an inline error only when the file exceeds the limit', () => {
        const tenMb = 10 * 1024 * 1024;
        const serverLimit = 8 * 1024 * 1024 - 128 * 1024;
        const okFile = { size: serverLimit } as File;
        const tooBigFile = { size: serverLimit + 1 } as File;

        expect(fileSizeError(null, tenMb, serverLimit)).toBeNull();
        expect(fileSizeError(okFile, tenMb, serverLimit)).toBeNull();
        expect(fileSizeError(tooBigFile, tenMb, serverLimit)).toContain(
            'which is over the 7.9 MB limit.',
        );
        expect(
            fileSizeError(
                tooBigFile,
                tenMb,
                serverLimit,
                'Try a smaller file or paste the text instead.',
            ),
        ).toContain('paste the text instead.');
    });
});
