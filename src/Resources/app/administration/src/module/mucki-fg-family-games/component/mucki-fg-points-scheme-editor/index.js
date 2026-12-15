import template from './mucki-fg-points-scheme-editor.html.twig';
import { addRow, removeRow, renumber, isValid } from '../../helper/points-scheme';

/**
 * Editor for a points scheme (rows place | points). Use with `v-model`.
 * Every change emits a complete new array (`update:modelValue`); the prop is never mutated.
 */
export default {
    template,

    compatConfig: Shopware.compatConfig,

    emits: ['update:modelValue'],

    props: {
        modelValue: {
            type: Array,
            required: false,
            default() {
                return [];
            },
        },

        disabled: {
            type: Boolean,
            required: false,
            default: false,
        },
    },

    computed: {
        rows() {
            return Array.isArray(this.modelValue) ? this.modelValue : [];
        },

        isValid() {
            return isValid(this.rows);
        },
    },

    methods: {
        onAddRow() {
            this.$emit('update:modelValue', addRow(this.rows));
        },

        onRemoveRow(index) {
            this.$emit('update:modelValue', removeRow(this.rows, index));
        },

        onChangePoints(index, value) {
            const rows = this.rows.map((row, rowIndex) => (
                rowIndex === index ? { ...row, points: value } : { ...row }
            ));
            this.$emit('update:modelValue', renumber(rows));
        },
    },
};
