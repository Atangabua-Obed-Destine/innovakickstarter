namespace MarketRush.Logic
{
    public enum StockStatus { Ok, Low, Restock }

    /// <summary>The manager's restock rule from Chapter 1 "Restock Alerts".</summary>
    public static class StockRules
    {
        public static StockStatus StatusFor(int quantity, int reorderLevel)
        {
            if (quantity <= reorderLevel) return StockStatus.Restock;
            if (quantity <= 2 * reorderLevel) return StockStatus.Low;
            return StockStatus.Ok;
        }
    }
}
