<script setup>
import { computed, ref } from "vue";
import axios from "axios";
import { useI18n } from "vue-i18n";
import { useToast } from "vue-toastification";

const { t } = useI18n();
const toast = useToast();

const busy = ref(false);
const result = ref(null);
const fixable = computed(() => (result.value?.rows ?? []).filter((row) => row.fixable));

async function run(request) {
  busy.value = true;
  try {
    const { data } = await request();
    result.value = data;
    return data;
  } catch (e) {
    toast.error(e.response?.data?.message || t("settingsFailed"));
  } finally {
    busy.value = false;
  }
}

const check = () => run(() => axios.get(route("settings.car_totals")));

async function fix() {
  if (!confirm(t("car_totals_confirm", { count: fixable.value.length }))) return;

  const items = fixable.value.map(({ id, kind }) => ({ id, kind }));
  const data = await run(() => axios.post(route("settings.car_totals.fix"), { items }));
  if (data) toast.success(t("car_totals_fixed", { count: data.fixed }));
}
</script>

<template>
  <section class="bg-slate-900 shadow rounded-xl p-6 border border-slate-700">
    <h3 class="text-lg font-bold mb-1 text-slate-100">{{ $t("car_totals_title") }}</h3>
    <p class="text-sm text-slate-300 mb-4 leading-relaxed">{{ $t("car_totals_hint") }}</p>

    <div class="flex flex-wrap gap-2">
      <button
        type="button"
        class="min-h-[42px] rounded-lg bg-sky-600 px-4 py-2 text-sm font-semibold text-white hover:bg-sky-500 disabled:opacity-50"
        :disabled="busy"
        @click="check"
      >
        {{ busy ? $t("car_totals_running") : $t("car_totals_check") }}
      </button>
      <button
        v-if="fixable.length"
        type="button"
        class="min-h-[42px] rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-500 disabled:opacity-50"
        :disabled="busy"
        @click="fix"
      >
        {{ $t("car_totals_fix") }} ({{ fixable.length }})
      </button>
    </div>

    <template v-if="result">
      <p
        class="mt-4 text-sm font-semibold"
        :class="result.rows.length ? 'text-amber-300' : 'text-emerald-300'"
      >
        {{
          result.rows.length
            ? $t("car_totals_wrong", { count: result.rows.length, checked: result.checked })
            : $t("car_totals_ok", { checked: result.checked })
        }}
      </p>

      <div v-if="result.rows.length" class="mt-3 max-h-80 overflow-auto rounded-lg border border-slate-700">
        <table class="w-full text-center text-sm text-slate-200">
          <thead class="bg-slate-950 text-xs text-slate-400">
            <tr>
              <th class="px-2 py-2">{{ $t("car_type") }}</th>
              <th class="px-2 py-2">{{ $t("car_totals_client") }}</th>
              <th class="px-2 py-2">{{ $t("car_totals_kind") }}</th>
              <th class="px-2 py-2">{{ $t("car_totals_stored") }}</th>
              <th class="px-2 py-2">{{ $t("car_totals_expected") }}</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-800">
            <tr v-for="row in result.rows" :key="`${row.id}-${row.kind}`">
              <td class="px-2 py-2">
                <div class="font-semibold">{{ row.car_type }}</div>
                <div class="font-mono text-xs text-slate-400" dir="ltr">{{ row.vin }} · {{ row.lot }}</div>
              </td>
              <td class="px-2 py-2">{{ row.client || "—" }}</td>
              <td class="px-2 py-2">{{ row.kind === "sale" ? $t("car_totals_sale") : $t("car_totals_purchase") }}</td>
              <td class="px-2 py-2 font-mono text-rose-300">{{ row.stored }}</td>
              <td class="px-2 py-2 font-mono text-emerald-300">
                {{ row.fixable ? row.expected : $t("car_totals_manual") }}
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </template>
  </section>
</template>
