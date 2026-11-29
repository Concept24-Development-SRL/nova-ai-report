/**
 * Segmentele (din comenzi, RFM) și etapele clientului, cu explicația afișată la trecerea mouse-ului.
 * Regulile sunt în aplicație (CustomerProfileBuilder::segment / ::stage); textele de aici trebuie să le urmeze.
 */
export const SEGMENTS = { champions: 'Champions', loyal: 'Loyal', potential: 'Potential', new: 'New', at_risk: 'At risk', hibernating: 'Hibernating', lost: 'Lost', none: 'No orders' }

export const SEGMENT_HELP = {
    champions: 'Bought recently and often (R ≥ 4, F ≥ 4): the best customers. Reward them, give early access, ask for reviews.',
    loyal: 'Buy steadily (R ≥ 3, F ≥ 3). Good for loyalty programmes and complementary products.',
    potential: 'Bought recently, but still rarely. Can become loyal: push the second and third order.',
    new: 'A single order, in the last 60 days. The series that leads to the second order.',
    at_risk: 'Used to buy often, but no order for more than 4 months (R ≤ 2, F ≥ 3). First in line for win-back.',
    hibernating: 'Few orders, the last one more than 4 months ago (R ≤ 2). Win back only with a strong offer.',
    lost: 'Last order more than a year ago. Win-back campaigns, or leave them out of paid campaigns.',
    none: 'Account without any valid order (cancelled orders do not count).',
}

export const STAGES = { explore: 'Explores', compare: 'Compares', decide: 'Decides', customer: 'Active customer', inactive: 'Inactive' }

export const STAGE_HELP = {
    explore: 'Browsed the shop in the last 90 days, without comparing products or adding to the wishlist.',
    compare: 'Looked at several products from the same category or added to the wishlist in the last 90 days.',
    decide: 'Added to cart or started an order in the last 14 days and has not ordered since.',
    customer: 'Ordered in the last 90 days.',
    inactive: 'No order and no browsing in the last 90 days.',
}

export const RFM_HELP = 'R = how recently (by days since the last order: 5 = at most 30 days, 1 = more than 240), F = how often, M = how much, compared with the other customers of the shop (5 = the best fifth).'
