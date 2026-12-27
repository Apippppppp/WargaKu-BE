<template>
  <Drawer :show="show" title="Detail Transaksi Pembayaran" @close="close">
    <div v-if="loading" class="py-8 text-center text-sm text-[var(--muted)]">
      Memuat detail transaksi...
    </div>

    <div v-else-if="error" class="py-4">
      <div class="p-3 rounded-xl bg-red-50 text-red-600 text-xs font-semibold">
        {{ error }}
      </div>
    </div>

    <div v-else-if="detail" class="space-y-5">
      <!-- Status Transaksi & Nominal -->
      <div class="bg-[var(--surface-2)] p-4 rounded-2xl border border-[var(--line)] text-center space-y-2">
        <StatusChip :status="detail.status" class="inline-block" />
        <div class="text-2xl font-bold font-heading text-[var(--ink)]">
          <Money :value="detail.amount" />
        </div>
        <p class="text-xs text-[var(--muted)]">
          {{ detail.dateTime }}
        </p>
      </div>

      <!-- Detail Pembayar & Rumah -->
      <div class="space-y-2">
        <h5 class="text-xs font-bold uppercase tracking-wider text-[var(--muted)]">Informasi Pembayar</h5>
        <div class="bg-white p-3 rounded-xl border border-[var(--line)] space-y-2 text-xs">
          <div class="flex justify-between">
            <span class="text-[var(--muted)]">Nama Warga</span>
            <span class="font-semibold text-[var(--ink)]">{{ detail.residentName || '-' }}</span>
          </div>
          <div class="flex justify-between">
            <span class="text-[var(--muted)]">Nomor Rumah</span>
            <span class="font-semibold text-[var(--ink)]">Rumah {{ detail.houseNo }}</span>
          </div>
          <div class="flex justify-between">
            <span class="text-[var(--muted)]">Metode Pembayaran</span>
            <span class="font-semibold text-[var(--ink)]">{{ detail.method }}</span>
          </div>
          <div v-if="detail.reference" class="flex justify-between">
            <span class="text-[var(--muted)]">Referensi / Catatan</span>
            <span class="font-semibold text-[var(--ink)]">{{ detail.reference }}</span>
          </div>
          <div v-if="detail.confirmedAt" class="flex justify-between">
            <span class="text-[var(--muted)]">Dikonfirmasi Pada</span>
            <span class="font-semibold text-[var(--ink)]">{{ detail.confirmedAt }}</span>
          </div>
        </div>
      </div>

      <!-- Penolakan jika DITOLAK -->
      <div v-if="detail.reason" class="p-3 rounded-xl bg-red-50 border border-red-200 text-xs text-red-700 space-y-1">
        <div class="font-bold">Alasan Penolakan:</div>
        <div>{{ detail.reason }}</div>
      </div>

      <!-- Tagihan Terkait -->
      <div v-if="detail.bill" class="space-y-2">
        <h5 class="text-xs font-bold uppercase tracking-wider text-[var(--muted)]">Tagihan Terkait</h5>
        <div class="bg-white p-3 rounded-xl border border-[var(--line)] space-y-2 text-xs">
          <div class="flex justify-between font-semibold text-[var(--ink)]">
            <span>{{ detail.bill.title }}</span>
            <StatusChip :status="detail.bill.status" />
          </div>
          <div class="flex justify-between text-[var(--muted)]">
            <span>Periode: {{ detail.bill.period }}</span>
            <span>Total Tagihan: <Money :value="detail.bill.totalAmount" /></span>
          </div>
        </div>
      </div>

      <!-- Bukti & Invoice Buttons -->
      <div class="space-y-2 pt-2 border-t border-[var(--line)]">
        <button
          v-if="detail.proofUrl"
          @click="openProof"
          class="w-full py-2 px-3 rounded-xl bg-[var(--surface-2)] hover:bg-[var(--line)] text-[var(--ink)] text-xs font-semibold cursor-pointer transition text-center"
        >
          Lihat Bukti Pembayaran
        </button>

        <div v-if="detail.invoiceAvailable" class="flex gap-2 pt-2">
          <a
            :href="`/api/payments/${detail.id}/invoice`"
            target="_blank"
            class="flex-1 py-2 px-3 rounded-xl bg-white border border-[var(--blue)] text-[var(--blue)] text-center text-xs font-semibold hover:bg-[var(--tint)] transition"
          >
            Pratinjau Invoice
          </a>
          <a
            :href="`/api/payments/${detail.id}/invoice/pdf`"
            target="_blank"
            class="flex-1 py-2 px-3 rounded-xl bg-[var(--blue)] text-white text-center text-xs font-semibold hover:bg-[var(--blue-d)] transition"
          >
            Download PDF
          </a>
        </div>
      </div>
    </div>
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
  transactionId: { type: [Number, String], default: null },
});

const emit = defineEmits(['close', 'open-proof']);

const loading = ref(false);
const error = ref('');
const detail = ref(null);

watch(
  () => [props.show, props.transactionId],
  async ([isShown, id]) => {
    if (!isShown || !id) {
      detail.value = null;
      return;
    }
    loading.value = true;
    error.value = '';
    try {
      detail.value = await api.get(`/payments/${id}`);
    } catch (e) {
      error.value = e.message || 'Gagal memuat detail transaksi.';
    } finally {
      loading.value = false;
    }
  },
  { immediate: true }
);

function close() {
  emit('close');
}

function openProof() {
  if (detail.value) {
    emit('open-proof', detail.value);
  }
}
</script>
