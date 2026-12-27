<template>
  <Drawer :show="show" title="Detail Tagihan" @close="close">
    <div v-if="loading" class="py-8 text-center text-sm text-[var(--muted)]">
      Memuat detail tagihan...
    </div>

    <div v-else-if="error" class="py-4">
      <div class="p-3 rounded-xl bg-red-50 text-red-600 text-xs font-semibold">
        {{ error }}
      </div>
    </div>

    <div v-else-if="detail" class="space-y-5">
      <!-- Info Utiliti Header Tagihan -->
      <div class="bg-[var(--surface-2)] p-4 rounded-2xl border border-[var(--line)] space-y-2">
        <div class="flex items-start justify-between gap-2">
          <h4 class="font-bold text-base text-[var(--ink)] leading-tight">
            {{ detail.bill.title }}
          </h4>
          <StatusChip :status="detail.bill.status" />
        </div>
        <p v-if="detail.bill.description" class="text-xs text-[var(--muted)] leading-relaxed">
          {{ detail.bill.description }}
        </p>
        <div class="grid grid-cols-2 gap-2 text-xs pt-2 border-t border-[var(--line)]">
          <div>
            <span class="text-[var(--muted)] block text-[10px]">Kategori</span>
            <span class="font-semibold text-[var(--ink)]">{{ detail.bill.category }}</span>
          </div>
          <div>
            <span class="text-[var(--muted)] block text-[10px]">Periode</span>
            <span class="font-semibold text-[var(--ink)]">{{ detail.bill.period }}</span>
          </div>
          <div>
            <span class="text-[var(--muted)] block text-[10px]">Jatuh Tempo</span>
            <span class="font-semibold text-[var(--ink)]">{{ detail.bill.dueDate }}</span>
          </div>
          <div v-if="detail.publisher">
            <span class="text-[var(--muted)] block text-[10px]">Penerbit</span>
            <span class="font-semibold text-[var(--ink)]">{{ detail.publisher }}</span>
          </div>
        </div>
      </div>

      <!-- Detail Ringkasan Pembayaran -->
      <div class="space-y-2">
        <h5 class="text-xs font-bold uppercase tracking-wider text-[var(--muted)]">Ringkasan Pembayaran</h5>
        <div class="bg-white p-3 rounded-xl border border-[var(--line)] space-y-2 text-xs">
          <div class="flex justify-between">
            <span class="text-[var(--muted)]">Total Tagihan</span>
            <Money :value="detail.totals.total" class="font-semibold text-[var(--ink)]" />
          </div>
          <div class="flex justify-between">
            <span class="text-[var(--muted)]">Telah Dibayar</span>
            <Money :value="detail.totals.paid" class="font-semibold text-emerald-600" />
          </div>
          <div v-if="detail.totals.pending > 0" class="flex justify-between">
            <span class="text-[var(--muted)]">Menunggu Verifikasi</span>
            <Money :value="detail.totals.pending" class="font-semibold text-amber-600" />
          </div>
          <div class="flex justify-between pt-2 border-t border-[var(--line)] font-bold">
            <span class="text-[var(--ink)]">Sisa Pembayaran</span>
            <Money :value="detail.totals.remaining" class="text-[var(--blue)]" />
          </div>
        </div>
      </div>

      <!-- Akses Invoice Pembayaran (Warga) -->
      <div v-if="detail.invoice && detail.invoice.available" class="bg-emerald-50 border border-emerald-200 p-3 rounded-xl space-y-2">
        <div class="flex items-center justify-between">
          <span class="text-xs font-semibold text-emerald-800">Invoice Pembayaran</span>
          <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-700">Tersedia</span>
        </div>
        <div class="flex gap-2">
          <a
            :href="`/api/payments/${detail.invoice.paymentId}/invoice`"
            target="_blank"
            class="flex-1 py-1.5 px-3 rounded-lg bg-white border border-emerald-300 text-emerald-700 text-center text-xs font-semibold hover:bg-emerald-100 transition"
          >
            Lihat Invoice
          </a>
          <a
            :href="`/api/payments/${detail.invoice.paymentId}/invoice/pdf`"
            target="_blank"
            class="flex-1 py-1.5 px-3 rounded-lg bg-emerald-600 text-white text-center text-xs font-semibold hover:bg-emerald-700 transition"
          >
            Cetak / Download PDF
          </a>
        </div>
      </div>

      <!-- Riwayat Transaksi Tagihan Ini -->
      <div class="space-y-2">
        <h5 class="text-xs font-bold uppercase tracking-wider text-[var(--muted)]">Riwayat Transaksi Tagihan Ini</h5>
        <div v-if="detail.payments && detail.payments.length > 0" class="space-y-2">
          <div
            v-for="p in detail.payments"
            :key="p.id"
            class="p-3 rounded-xl border border-[var(--line)] bg-white space-y-1.5 text-xs"
          >
            <div class="flex justify-between items-start">
              <div>
                <div class="font-semibold text-[var(--ink)]">{{ p.date }}</div>
                <div class="text-[10px] text-[var(--muted)]">{{ p.method }}</div>
              </div>
              <div class="text-right">
                <Money :value="p.amount" class="font-bold text-[var(--ink)] block" />
                <StatusChip :status="p.status" />
              </div>
            </div>
            <div v-if="p.reason" class="text-[10px] text-red-600 bg-red-50 p-1.5 rounded-lg">
              Alasan penolakan: {{ p.reason }}
            </div>
            <div v-if="p.proofUrl" class="pt-1">
              <button
                @click="openProof(p)"
                class="text-[10px] font-semibold text-[var(--blue)] hover:underline cursor-pointer"
              >
                Lihat Bukti Transfer
              </button>
            </div>
          </div>
        </div>
        <div v-else class="text-xs text-[var(--muted)] py-3 text-center bg-[var(--surface-2)] rounded-xl">
          Belum ada transaksi untuk tagihan ini.
        </div>
      </div>
    </div>

    <template #footer v-if="detail && detail.canPay">
      <button
        @click="emitPay"
        class="w-full py-2.5 rounded-xl bg-[var(--blue)] hover:bg-[var(--blue-d)] text-white text-xs font-semibold shadow-sm cursor-pointer transition"
      >
        Bayar Tagihan Ini (<Money :value="detail.payAmount" />)
      </button>
    </template>
  </Drawer>
</template>

<script setup>
import { ref, watch } from 'vue';
import { api } from '@/lib/api';
import Drawer from '@/components/common/Drawer.vue';
import StatusChip from '@/components/common/StatusChip.vue';
import Money from '@/components/common/Money.vue';

const props = defineProps({
  show: { type: Boolean, default: false },
  billId: { type: [Number, String], default: null },
});

const emit = defineEmits(['close', 'pay', 'open-proof']);

const loading = ref(false);
const error = ref('');
const detail = ref(null);

watch(
  () => [props.show, props.billId],
  async ([isShown, id]) => {
    if (!isShown || !id) {
      detail.value = null;
      return;
    }
    loading.value = true;
    error.value = '';
    try {
      detail.value = await api.get(`/bills/${id}`);
    } catch (e) {
      error.value = e.message || 'Gagal memuat detail tagihan.';
    } finally {
      loading.value = false;
    }
  },
  { immediate: true }
);

function close() {
  emit('close');
}

function emitPay() {
  close();
  emit('pay', detail.value?.bill);
}

function openProof(payment) {
  emit('open-proof', payment);
}
</script>
