/**
 * Components ("Bestandteile") of the item fields: when the list is shown and what is sent.
 * Single items and boxes have them with the switch "Hat Bestandteile", bulk items when their
 * unit "hat Bestandteile" (sets).
 */
type ComponentsForm = {
  kind: string;
  unit: string | number | null;
  has_components?: boolean;
  components?: { name: string; quantity: number | string }[];
};

export const showComponents = (
  form: ComponentsForm,
  componentUnits: string[],
): boolean =>
  form.kind === "bulk"
    ? componentUnits.includes(String(form.unit ?? ""))
    : !!form.has_components;

/**
 * The list to send: empty when it is not shown, lines without a name left out.
 */
export const sentComponents = (
  form: ComponentsForm,
  componentUnits: string[],
): { name: string; quantity: number }[] =>
  showComponents(form, componentUnits)
    ? (form.components ?? [])
        .filter((row) => row.name.trim() !== "")
        .map((row) => ({
          name: row.name.trim(),
          quantity: Number(row.quantity) || 1,
        }))
    : [];
