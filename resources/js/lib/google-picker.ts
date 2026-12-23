type PickerDocument = {
    id: string;
    name?: string;
};

type PickerResponse = {
    action: string;
    docs?: PickerDocument[];
};

type PickerInstance = {
    setVisible: (visible: boolean) => void;
};

type PickerBuilder = {
    addView: (view: unknown) => PickerBuilder;
    setOAuthToken: (token: string) => PickerBuilder;
    setDeveloperKey: (key: string) => PickerBuilder;
    setAppId: (appId: string) => PickerBuilder;
    setCallback: (callback: (data: PickerResponse) => void) => PickerBuilder;
    build: () => PickerInstance;
};

type PickerNamespace = {
    PickerBuilder: new () => PickerBuilder;
    ViewId: { SPREADSHEETS: unknown };
    Action: { PICKED: string; CANCEL: string };
};

type GoogleGlobal = {
    picker?: PickerNamespace;
};

type GapiGlobal = {
    load: (library: string, callback: () => void) => void;
};

type GoogleWindow = Window & {
    gapi?: GapiGlobal;
    google?: GoogleGlobal;
};

let pickerLoadPromise: Promise<void> | null = null;

export function loadGooglePicker(): Promise<void> {
    if (pickerLoadPromise) {
        return pickerLoadPromise;
    }

    pickerLoadPromise = new Promise<void>((resolve, reject) => {
        const googleWindow = window as GoogleWindow;

        const loadLibrary = (): void => {
            if (googleWindow.google?.picker) {
                resolve();
                return;
            }

            if (!googleWindow.gapi) {
                reject(new Error('Google API belum siap. Coba lagi.'));
                return;
            }

            googleWindow.gapi.load('picker', () => {
                if (googleWindow.google?.picker) {
                    resolve();
                } else {
                    reject(new Error('Google Picker gagal dimuat.'));
                }
            });
        };

        if (googleWindow.gapi) {
            loadLibrary();
            return;
        }

        const existing = document.querySelector<HTMLScriptElement>(
            'script[data-google-api="true"]',
        );

        if (existing) {
            existing.addEventListener('load', loadLibrary, { once: true });
            existing.addEventListener(
                'error',
                () => reject(new Error('Gagal memuat Google API.')),
                { once: true },
            );
            return;
        }

        const script = document.createElement('script');
        script.src = 'https://apis.google.com/js/api.js';
        script.async = true;
        script.defer = true;
        script.dataset.googleApi = 'true';
        script.addEventListener('load', loadLibrary, { once: true });
        script.addEventListener(
            'error',
            () => reject(new Error('Gagal memuat Google API.')),
            { once: true },
        );
        document.head.appendChild(script);
    });

    return pickerLoadPromise;
}

export async function openSpreadsheetPicker(options: {
    accessToken: string;
    apiKey: string;
    appId: string;
    onPicked: (document: PickerDocument) => void;
    onCancel?: () => void;
}): Promise<void> {
    await loadGooglePicker();

    const googleWindow = window as GoogleWindow;
    const picker = googleWindow.google?.picker;

    if (!picker) {
        throw new Error('Google Picker tidak tersedia.');
    }

    const builder = new picker.PickerBuilder()
        .addView(picker.ViewId.SPREADSHEETS)
        .setOAuthToken(options.accessToken)
        .setDeveloperKey(options.apiKey)
        .setAppId(options.appId)
        .setCallback((data: PickerResponse) => {
            if (data.action === picker.Action.PICKED) {
                const picked = data.docs?.[0];

                if (picked?.id) {
                    options.onPicked(picked);
                }

                return;
            }

            if (data.action === picker.Action.CANCEL) {
                options.onCancel?.();
            }
        });

    builder.build().setVisible(true);
}
