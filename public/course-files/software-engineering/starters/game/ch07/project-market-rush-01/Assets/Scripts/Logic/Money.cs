using System;
using System.Globalization;

namespace MarketRush.Logic
{
    /// <summary>Money in Market Rush is whole FCFA (no cents), like Nkwen Traders' prices.</summary>
    public static class Money
    {
        /// <summary>36005 -> "36,005 FCFA". Same format as formatFcfa in Chapter 4's format.js.</summary>
        public static string FormatFcfa(int amount)
        {
            string digits = Math.Abs((long)amount).ToString("N0", CultureInfo.InvariantCulture);
            return (amount < 0 ? "-" : "") + digits + " FCFA";
        }
    }
}
