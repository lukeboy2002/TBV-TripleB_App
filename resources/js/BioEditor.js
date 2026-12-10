/**
 * Kleine teksteditor voor "Over mij" in het profiel (gelijk in app en site).
 * TipTap wordt pas geladen als de editor op de pagina staat.
 *
 * Gebruik: <div x-data="bioEditor($wire.entangle('body'))"> … <div x-ref="editor" wire:ignore></div></div>
 */
window.bioEditor = (body) => {
    let editor = null; // buiten Alpine houden: TipTap werkt niet goed met reactieve proxies

    return {
        body,
        ready: false,
        tick: 0,

        async init() {
            const [{ Editor }, { default: StarterKit }] = await Promise.all([
                import(/* @vite-ignore */ 'https://esm.sh/@tiptap/core@2.6.6'),
                import(/* @vite-ignore */ 'https://esm.sh/@tiptap/starter-kit@2.6.6'),
            ]);

            editor = new Editor({
                element: this.$refs.editor,
                extensions: [StarterKit.configure({ heading: false, code: false, codeBlock: false, horizontalRule: false })],
                content: this.body || '',
                editorProps: {
                    attributes: {
                        class: 'min-h-32 space-y-2 px-4 py-3 text-sm text-slate-100 focus:outline-none [&_li]:ml-5 [&_ol]:list-decimal [&_ul]:list-disc',
                        'aria-label': 'Over mij',
                    },
                },
                onUpdate: ({ editor }) => {
                    this.body = editor.isEmpty ? '' : editor.getHTML();
                },
                onTransaction: () => {
                    this.tick++;
                },
            });

            this.ready = true;
        },

        destroy() {
            editor?.destroy();
        },

        run(command) {
            editor?.chain().focus()[command]().run();
        },

        isActive(name) {
            this.tick;

            return editor?.isActive(name) ?? false;
        },
    };
};
