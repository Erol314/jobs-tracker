const dollars = new Intl.NumberFormat('en-US', {
    style: 'currency',
    currency: 'USD',
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
});

/** An estimated Claude cost: "$0.42", and "< $0.01" for a little that would round to nothing. */
export function usd(amount: number): string {
    return amount > 0 && amount < 0.005 ? '< $0.01' : dollars.format(amount);
}
