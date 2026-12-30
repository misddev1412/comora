/*
 * TipTap mark for App\Filament\Forms\RichEditor\FontSizePlugin. The project has no JavaScript build, so this is the
 * plain object TipTap reads from an extension (type, name, config) instead of a bundled Mark.create() call.
 */
const SIZES = ['14', '16', '18', '20', '24', '28', '32'];
const name = 'fontSize';

export default {
    type: 'mark',
    name,
    parent: null,
    child: null,
    options: {},
    storage: {},
    config: {
        name,
        parseHTML: () => [{ tag: 'span[data-font-size]' }],
        renderHTML({ HTMLAttributes }) {
            const size = HTMLAttributes['data-font-size'];

            return ['span', SIZES.includes(size) ? { ...HTMLAttributes, style: `font-size: ${size / 16}rem` } : HTMLAttributes, 0];
        },
        addAttributes: () => ({
            'data-font-size': {
                default: null,
                parseHTML: element => element.getAttribute('data-font-size'),
            },
        }),
        addCommands: () => ({
            setFontSize: size => ({ commands }) => commands.setMark(name, { 'data-font-size': size }),
            unsetFontSize: () => ({ commands }) => commands.unsetMark(name),
        }),
    },
};
