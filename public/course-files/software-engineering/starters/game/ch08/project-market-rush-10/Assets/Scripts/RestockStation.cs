using MarketRush.Logic;
using TMPro;
using UnityEngine;

/// <summary>Walk onto the station to restock every crate that shows RESTOCK (red).
/// Each restock is 5 items at half price each, paid from the day's takings.</summary>
public class RestockStation : MonoBehaviour
{
    [SerializeField] private ProductCrate[] crates;
    [SerializeField] private DayController day;
    [SerializeField] private PriceLoader prices;
    [SerializeField] private TMP_Text messageText;

    private void OnTriggerEnter2D(Collider2D other)
    {
        if (!other.CompareTag("Player")) return;

        int restocked = 0;
        int tooExpensive = 0;
        // TODO 7: for each crate that shows RESTOCK:
        //   - work out the cost with RestockRules and the crate's CURRENT price (live or shelf: ask PriceLoader);
        //   - try to pay with day.TrySpend. Paid? add a batch of stock and count it. Not paid? count it as too expensive.
        //   Never touch the Wallet directly here: DayController must raise TakingsChanged so the HUD updates.

        if (restocked == 0 && tooExpensive == 0) messageText.text = "Nothing to restock";
        else if (tooExpensive == 0) messageText.text = $"Restocked {restocked} crate(s)";
        else messageText.text = $"Restocked {restocked}. Not enough takings for {tooExpensive} more";
    }
}
