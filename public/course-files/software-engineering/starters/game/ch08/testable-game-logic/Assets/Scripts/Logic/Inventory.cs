using System;
using System.Collections.Generic;

namespace MarketRush.Logic
{
    /// <summary>How many of each product the stall holds, by Nkwen product id.
    /// A product the stall has never stocked simply has quantity 0.</summary>
    public class Inventory
    {
        // product id -> quantity. Like a JavaScript Map from numbers to numbers.
        private readonly Dictionary<int, int> quantities = new Dictionary<int, int>();

        public int Quantity(int productId)
        {
            // TODO 4: return the stored quantity, or 0 if the id is not in the dictionary (use TryGetValue).
            throw new NotImplementedException("TODO 4 (Inventory.Quantity)");
        }

        /// <summary>Adds items to the shelf. At least 1.</summary>
        public void Restock(int productId, int amount)
        {
            // TODO 5: refuse amount <= 0 with ArgumentOutOfRangeException. Otherwise add amount to the quantity.
            throw new NotImplementedException("TODO 5 (Inventory.Restock)");
        }

        /// <summary>Takes one item. Returns false, and changes nothing, when there is none left.</summary>
        public bool TryTake(int productId)
        {
            // TODO 6: none left? return false. Otherwise store one less and return true.
            throw new NotImplementedException("TODO 6 (Inventory.TryTake)");
        }

        /// <summary>OK / LOW / RESTOCK for this product, using the Chapter 1 rule in StockRules.</summary>
        public StockStatus Status(int productId, int reorderLevel)
        {
            // TODO 7: one line. Do not write the rule again: call StockRules.
            throw new NotImplementedException("TODO 7 (Inventory.Status)");
        }
    }
}
