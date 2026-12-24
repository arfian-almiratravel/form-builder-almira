export const META_PIXEL_CUSTOM_SUBMIT_EVENT = 'Almira.FormSubmitted';

export const META_PIXEL_SUBMIT_EVENTS = [
    META_PIXEL_CUSTOM_SUBMIT_EVENT,
    'ViewContent',
    'AddToCart',
    'InitiateCheckout',
    'AddCustomerInfo',
    'AddPaymentInfo',
    'Purchase',
    'AddToWishlist',
    'Lead',
    'CompleteRegistration',
    'Contact',
    'CustomizeProduct',
    'Donate',
    'FindLocation',
    'Schedule',
    'Search',
    'StartTrial',
    'Subscribe',
] as const;

export type MetaPixelSubmitEvent = (typeof META_PIXEL_SUBMIT_EVENTS)[number];
