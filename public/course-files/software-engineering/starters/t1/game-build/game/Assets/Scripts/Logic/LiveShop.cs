using System;
using System.Collections.Generic;

namespace MarketRush.Logic
{
    /// <summary>
    /// What the squad's Orders API tells the game about one branch: today's prices and how much
    /// stock the branch really has. Plain C#, so it is tested with dotnet test like the rest of Logic.
    /// When the API cannot be reached, nothing is known and the game plays with its own shelf values.
    /// </summary>
    public class LiveShop
    {
        /// <summary>No Nkwen product costs a million FCFA: a bigger price is a bug in the data, not a price.</summary>
        public const int MaxPriceFcfa = 1000000;

        private readonly Dictionary<int, int> prices = new Dictionary<int, int>();
        private readonly Dictionary<int, int> branchStock = new Dictionary<int, int>();

        public int KnownPrices => prices.Count;

        /// <summary>Keeps a price from the API. False (and nothing kept) for a bad id or a price that cannot be right.</summary>
        public bool AcceptPrice(int productId, int priceFcfa)
        {
            // TODO 1: refuse (return false, keep nothing) an id of 0 or less, a price of 0 or less,
            // or a price above MaxPriceFcfa. Otherwise keep it in prices and return true.
            throw new NotImplementedException("TODO 1 (LiveShop.AcceptPrice)");
        }

        /// <summary>The API price when we have one, otherwise the shelf price from the ProductData asset.</summary>
        public int PriceOf(int productId, int shelfPriceFcfa)
        {
            return prices.TryGetValue(productId, out int price) ? price : shelfPriceFcfa;
        }

        /// <summary>Keeps the branch's stock for a product. A negative quantity is a data error and is ignored.</summary>
        public bool AcceptStock(int productId, int quantity)
        {
            // TODO 2: refuse an id of 0 or less or a negative quantity (0 is a real answer: sold out).
            throw new NotImplementedException("TODO 2 (LiveShop.AcceptStock)");
        }

        /// <summary>
        /// How many items a crate starts the day with: the branch's real stock, but never more than the
        /// game's crate size. Unknown stock (offline) means a full crate, so the game still plays.
        /// </summary>
        public int StartingStock(int productId, int crateSize)
        {
            // TODO 3: 0 for a crate size of 0 or less; crateSize when the stock is unknown;
            // otherwise the smaller of the branch stock and crateSize.
            throw new NotImplementedException("TODO 3 (LiveShop.StartingStock)");
        }
    }
}
