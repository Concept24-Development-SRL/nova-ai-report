import { t } from './i18n.js'

/**
 * Human-readable labels for KPI event names, funnel names, and funnel step names.
 * Falls back to a title-cased version of the slug when no explicit label exists.
 */

const EVENT_LABELS = {
    view_item_list: 'Item List Viewed',
    cart_abandoned: 'Cart Abandoned',
    stock_alert_signup: 'Stock Alert Signup',
    price_alert_signup: 'Price Alert Signup',
    review_submitted: 'Review Submitted',
    contact_form_submit: 'Contact Form Submitted',

    // UX
    scroll_depth:        'Scroll Depth',
    page_engagement:     'Page engagement time',
    rage_click:          'Rage Click',
    menu_click:          'Menu Click',
    filter_used:         'Filter Used',
    pagination_click:    'Pagination Click',
    homepage_viewed:     'Homepage Viewed',
    image_zoom:          'Image Zoom',
    tab_click:           'Tab Click',

    // Navigation / catalog
    page_view:           'Page View',
    category_view:       'Category View',
    select_item:         'Item Selected',
    view_item:           'Product Viewed',
    search_performed:    'Search Performed',
    search_result_click: 'Search Result Click',
    no_results:          'Search Without Results',
    // Content bands, account, post-purchase
    band_view:           'Content Band Viewed',
    band_click:          'Content Band Click',
    user_signed_in:      'Signed In',
    newsletter_signup:   'Newsletter Signup',
    return_requested:    'Return Requested',

    // Sales / cart
    add_to_cart:         'Add to Cart',
    remove_from_cart:    'Removed from Cart',
    add_to_wishlist:     'Added to Wishlist',
    remove_from_wishlist: 'Removed from Wishlist',
    view_cart:           'Cart Viewed',

    // Checkout
    begin_checkout:      'Begin Checkout',
    checkout_step:       'Checkout Step',
    add_shipping_info:   'Shipping Info Added',
    add_payment_info:    'Payment Info Added',
    payment_attempt:     'Payment Attempt',
    payment_success:     'Payment Success',
    payment_error:       'Payment Error',
    checkout_error:      'Checkout Error',
    voucher_applied:     'Voucher Applied',
    voucher_failed:      'Voucher Failed',
    purchase:            'Purchase',

    // Recommendations
    rec_exposure:        'Recommendation Block Shown',
    rec_served:          'Personal Recommendations Served',

    // Account
    sign_up:             'Sign Up',
    sign_up_started:     'Registration Form Shown',
    assistant_opened:    'Assistant Opened',
    login:               'Login',
    logout:              'Logout',
}

const FUNNEL_LABELS = {
    visit_to_purchase:     'Visit → Purchase',
    checkout:              'Cart → Purchase',
    checkout_steps:        'Checkout, step by step',
    product_to_purchase:   'Product page → Purchase',
    search_to_purchase:    'Search → Purchase',
    category_to_cart:      'Category → Cart',
    band_to_cart:          'Content bands → Cart',
    signup:                'New account',
    assistant_to_purchase: 'AI Assistant → Purchase',
}

const STEP_LABELS = {
    // Funnel steps reuse event labels where possible
    ...EVENT_LABELS,
    // Checkout-specific step names
    address:  'Address',
    shipping: 'Shipping',
    payment:  'Payment',
    review:   'Checkout review',
    // Sections of the checkout Details page, top to bottom (funnel checkout_steps), then the Summary page
    contact:          'Contact details',
    shipping_address: 'Delivery address',
    billing_address:  'Billing address',
    shipping_method:  'Shipping method',
    payment_method:   'Payment method',
    terms:            'Terms and conditions',
    summary:          'Order summary',
    // AI assistant funnel: opened, then a click on a product recommended in the chat
    assistant_opened: 'Assistant opened',
    assistant_click:  'AI Assistant Click',
}

const PAGE_TYPE_LABELS = {
    home:      'Home',
    category:  'Category',
    product:   'Product',
    cart:      'Cart',
    checkout:  'Checkout',
    account:   'Account',
    search:    'Search',
    static:    'Static',
    unknown:   'Unknown',
}

const DOMAIN_LABELS = {
    navigation: 'Domain: navigation',
    ux: 'Domain: ux',
    search: 'Domain: search',
    product: 'Domain: product',
    cart: 'Domain: cart',
    checkout: 'Domain: checkout',
    payment: 'Domain: payment',
    promo: 'Domain: promo',
    wishlist: 'Domain: wishlist',
    alerts: 'Domain: alerts',
    post_purchase: 'Domain: post_purchase',
    account: 'Domain: account',
    lead: 'Domain: lead',
    content: 'Domain: content',
    category: 'Domain: category',
    homepage: 'Domain: homepage',
    recommendation: 'Domain: recommendation',
}

/** Convert any slug to Title Case as fallback. */
function titleCase(slug) {
    if (!slug) return ''
    return String(slug)
        .replace(/[_-]+/g, ' ')
        .replace(/\b\w/g, (c) => c.toUpperCase())
}

export function labelEvent(slug) {
    return t(EVENT_LABELS[slug] ?? titleCase(slug))
}

export function labelDomain(slug) {
    return t(DOMAIN_LABELS[slug] ?? titleCase(slug))
}

export function labelFunnel(slug) {
    return t(FUNNEL_LABELS[slug] ?? titleCase(slug))
}

export function labelStep(slug) {
    return t(STEP_LABELS[slug] ?? titleCase(slug))
}

export function labelPageType(slug) {
    return t(slug ? (PAGE_TYPE_LABELS[slug] ?? titleCase(slug)) : 'Unknown')
}
