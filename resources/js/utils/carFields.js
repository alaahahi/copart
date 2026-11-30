export const CAR_FIELD_LABELS = {
  americaPrice: 'سعر السيارة أمريكا',
  americaTransfer: 'نقل امريكا',
  recovery: 'شحن',
  repairExpenses: 'مصاريف تصليح',
  erbilTransfer: 'نقل أربيل',
  erbilShipping: 'شحن أربيل وتخليص',
  erbilClearance: 'تخليص',
  erbilTransferFee: 'نقل',
  erbilBorderRepair: 'تصليح حدود',
  erbilCustoms: 'جمرك',
  erbilExpenses: 'مصاريف أربيل',
};

export const asCarNumber = (v) => {
  if (v === null || v === undefined || v === '') return 0;
  if (typeof v === 'number') return Number.isFinite(v) ? v : 0;
  const n = Number.parseFloat(String(v).replace(/,/g, ''));
  return Number.isFinite(n) ? n : 0;
};

/** Sum of the 5 نقل اربيل breakdown fields (without commission). */
export const erbilTransferSubtotal = (car, sales = false) => {
  const suffix = sales ? '_s' : '';
  return (
    asCarNumber(car?.[`expenses${suffix}`]) +
    asCarNumber(car?.[`erbil_clearance${suffix}`]) +
    asCarNumber(car?.[`erbil_transfer${suffix}`]) +
    asCarNumber(car?.[`erbil_border_repair${suffix}`]) +
    asCarNumber(car?.[`erbil_customs${suffix}`])
  );
};

/** Full نقل اربيل total including legacy Erbil expenses field and standalone commission. */
export const erbilTransferTotal = (car, sales = false) => {
  const suffix = sales ? '_s' : '';
  const standaloneCommission = asCarNumber(car?.[sales ? 'sales_commission' : 'purchase_commission']);
  return erbilTransferSubtotal(car, sales)
    + asCarNumber(car?.[`commission${suffix}`])
    + standaloneCommission;
};

/** Ensure edit forms have the new erbil fields (old data stays in expenses). */
export const ensureErbilFormFields = (formData, sales = false) => {
  const fields = sales
    ? [
        'expenses_s',
        'erbil_clearance_s',
        'erbil_transfer_s',
        'erbil_border_repair_s',
        'erbil_customs_s',
        'commission_s',
        'sales_commission',
      ]
    : [
        'expenses',
        'erbil_clearance',
        'erbil_transfer',
        'erbil_border_repair',
        'erbil_customs',
        'commission',
        'purchase_commission',
      ];

  fields.forEach((key) => {
    if (formData[key] === undefined || formData[key] === null) {
      formData[key] = 0;
    }
  });

  return formData;
};

/** Copy purchase-side erbil values to sales when sales fields are empty. */
export const syncSalesErbilFromPurchase = (formData) => {
  const pairs = [
    ['expenses', 'expenses_s'],
    ['erbil_clearance', 'erbil_clearance_s'],
    ['erbil_transfer', 'erbil_transfer_s'],
    ['erbil_border_repair', 'erbil_border_repair_s'],
    ['erbil_customs', 'erbil_customs_s'],
    ['commission', 'commission_s'],
    ['purchase_commission', 'sales_commission'],
  ];

  pairs.forEach(([purchaseKey, salesKey]) => {
    if (!asCarNumber(formData[salesKey]) && asCarNumber(formData[purchaseKey])) {
      formData[salesKey] = formData[purchaseKey];
    }
  });

  return ensureErbilFormFields(formData, true);
};
