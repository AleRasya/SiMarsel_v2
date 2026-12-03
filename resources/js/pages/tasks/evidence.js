/**
 * Helper murni untuk evidence tugas (STEAM-264). Batas file mengikuti backend (`meta.evidence`); nilai bawaan di sini
 * hanya dipakai bila meta belum termuat, dan sama dengan StoreTaskEvidenceRequest::MIMES dan config/tasklist.php.
 */
export const DEFAULT_EVIDENCE_RULES = Object.freeze({
    extensions: ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png'],
    max_kilobytes: 10240,
    max_size_label: '10 MB',
});

export const evidenceRules = (meta) => ({ ...DEFAULT_EVIDENCE_RULES, ...(meta?.evidence ?? {}) });

export const evidenceAccept = (rules) => rules.extensions.map((extension) => `.${extension}`).join(',');

export const evidenceHint = (rules) => `${rules.extensions.join(', ').toUpperCase()} · maks. ${rules.max_size_label}`;

export function formatFileSize(bytes) {
    if (!Number.isFinite(bytes) || bytes < 0) return '';
    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1024 * 1024) return `${Math.round(bytes / 1024)} KB`;

    return `${(bytes / (1024 * 1024)).toFixed(1).replace(/\.0$/, '')} MB`;
}

/**
 * Pesan kesalahan untuk file yang dipilih, atau null bila lolos. Server tetap yang menentukan.
 */
export function fileError(file, rules) {
    if (!file) return 'Pilih file evidence.';

    const extension = file.name.includes('.') ? file.name.split('.').pop().toLowerCase() : '';
    if (!rules.extensions.includes(extension)) {
        return `Jenis file tidak didukung. Format yang diperbolehkan: ${rules.extensions.join(', ').toUpperCase()}.`;
    }
    if (file.size > rules.max_kilobytes * 1024) return `Ukuran file maksimal ${rules.max_size_label}.`;

    return null;
}

/**
 * Jenis tampilan evidence dari respons backend: 'image' | 'document' | 'link'. Evidence lama tanpa `kind` dibaca dari tipenya.
 */
export const evidenceKind = (evidence) => evidence.kind ?? (evidence.type === 'link' || evidence.url ? 'link' : 'document');

export const evidenceTitle = (evidence) => evidence.file_name ?? evidence.url ?? 'Evidence';

/**
 * Label singkat jenis dokumen (PDF, DOC, DOCX) dari nama file, untuk lencana di daftar.
 */
export const documentLabel = (evidence) => {
    const extension = evidence.file_name?.includes('.') ? evidence.file_name.split('.').pop().toUpperCase() : '';

    return extension || 'FILE';
};

export function linkHost(url) {
    try {
        return new URL(url).host;
    } catch {
        return '';
    }
}
