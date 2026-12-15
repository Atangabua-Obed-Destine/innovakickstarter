using System;

namespace MarketRush.Logic
{
    /// <summary>What a restock costs at the restock station.</summary>
    public static class RestockRules
    {
        /// <summary>A restock always brings this many items.</summary>
        public const int BatchSize = 5;

        /// <summary>Half the shelf price per item, rounded DOWN to whole FCFA, times the number of items.</summary>
        public static int CostFor(int priceFcfa, int count)
        {
            // TODO 1: refuse a negative price or a negative count (ArgumentOutOfRangeException).
            //         Then work out the price of ONE item first (half, in whole FCFA), and multiply.
            //         Careful: the order matters for odd prices. Your own tests must prove which order you chose.
            throw new NotImplementedException("TODO 1 (RestockRules.CostFor)");
        }
    }
}
