import { usePage } from '@inertiajs/react';

const BUILT_IN_LABELS = { cash: 'Tunai', qris: 'QRIS' };

/**
 * Peta label metode bayar {kode: nama}: Tunai, QRIS, dan metode tambahan
 * dari Master > Metode Pembayaran (dibagikan server lewat Inertia,
 * `paymentMethodLabels`). Kode yang tidak dikenal tampil apa adanya.
 */
export function usePaymentLabels(overrides = {}) {
    const shared = usePage().props.paymentMethodLabels ?? {};
    return { ...BUILT_IN_LABELS, ...shared, ...overrides };
}
