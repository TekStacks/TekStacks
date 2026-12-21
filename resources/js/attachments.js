// Never rejects: a refused file resolves to null.
export function uploadAttachment({ $wire, key, statePath, types, maxKb }, file, say) {
    if (types && types.length && !types.includes(file.type)) {
        say(`${file.name} is not a kind of file that can be attached here.`, true);

        return Promise.resolve(null);
    }
    if (maxKb && file.size > maxKb * 1024) {
        say(`${file.name} is larger than ${maxKb >= 1024 ? Math.round(maxKb / 102.4) / 10 + ' MB' : maxKb + ' KB'}.`, true);

        return Promise.resolve(null);
    }
    say(`Uploading ${file.name}`);

    return new Promise((resolve) => {
        const fail = (message) => {
            say(message, true);
            resolve(null);
        };
        $wire.upload(`componentFileAttachments.${statePath}`, file, async () => {
            try {
                const saved = await $wire.callSchemaComponentMethod(key, 'attachUploadedFile');
                if (!saved || saved.error || !saved.url) return fail(saved?.error ?? `${file.name} could not be attached.`);
                say('');
                resolve({ url: saved.url, name: saved.name || file.name, image: Boolean(saved.image) });
            } catch (e) {
                fail(`${file.name} could not be attached.`);
            }
        }, () => fail(`${file.name} did not upload. Try again.`), (event) => {
            say(`Uploading ${file.name} (${event.detail?.progress ?? 0}%)`);
        });
    });
}
