// C# for JavaScript Developers - Nkwen Traders practice file (Chapter 7, Game pathway).
// Run it: paste the WHOLE file into https://dotnetfiddle.net
//         (Language: C#, Project Type: Console, Compiler: .NET 10) and press Run.
// Fill in every TODO. The self-check at the bottom tells you what is still wrong.
// Answer the three questions from the lesson in a comment at the very top of this file.

using System;
using System.Collections.Generic;
using System.Globalization;

// ---------- TODO 1: money as text ----------
// A static class holds helper methods. You call them without "new": Money.FormatFcfa(600).
public static class Money
{
    // Return the amount with a comma for thousands and " FCFA" after it.
    // Format example: 1500 gives "1,500 FCFA". Negative amounts keep their minus sign.
    // Hint: number.ToString("N0", CultureInfo.InvariantCulture) adds the commas,
    // and InvariantCulture makes it the same on every computer.
    public static string FormatFcfa(int amount)
    {
        // TODO 1: write this method.
        return "";
    }
}

// ---------- The Product class (TODO 2, 3 and 4 are inside it) ----------
public class Product
{
    // Properties with only "get" can be set once, in the constructor, and never changed.
    public int Id { get; }
    public string Name { get; }
    public int PriceFcfa { get; }

    // A private field: only code inside Product can use it.
    // Dictionary<string, int> is like a JavaScript object used as a map: { NKW: 37, ML4: 0 }.
    private readonly Dictionary<string, int> stock;

    // ---------- TODO 2: the constructor ----------
    // A constructor runs when you write "new Product(...)". Copy each parameter into its property or field.
    public Product(int id, string name, int priceFcfa, Dictionary<string, int> stock)
    {
        // TODO 2: copy the parameters. Inside the class, this.stock means the field, stock means the parameter.
    }

    // ---------- TODO 3: a label ----------
    // Return a label such as "Bread (loaf) (600 FCFA)". Use string interpolation: $"...{...}..."
    // and Money.FormatFcfa for the price.
    public string Label()
    {
        // TODO 3: write this method.
        return "";
    }

    // ---------- TODO 4: stock at one branch ----------
    // Return the stock at one branch. A branch that is not in the dictionary
    // (for example LMB, Limbe, which is not open yet) has 0.
    // Careful: stock["LMB"] would throw an exception. Hint: stock.TryGetValue(branch, out int quantity)
    public int StockAt(string branch)
    {
        // TODO 4: write this method.
        return -1;
    }
}

// ---------- The shop's helper methods (TODO 5 to 8) ----------
public static class Shop
{
    // ---------- TODO 5 ----------
    // Return the product with this id, or null if there is none.
    // Use a foreach loop: foreach (Product p in products) { ... }
    public static Product FindProduct(List<Product> products, int id)
    {
        // TODO 5: write this method.
        return null;
    }

    // ---------- TODO 6 ----------
    // Return the total of the basket in FCFA: price x quantity for every line.
    // The basket maps a product id to a quantity. Skip any id that is not in products.
    // Hint: foreach (KeyValuePair<int, int> line in basket) gives line.Key and line.Value. Reuse FindProduct.
    public static int BasketTotal(List<Product> products, Dictionary<int, int> basket)
    {
        // TODO 6: write this method.
        return 0;
    }

    // ---------- TODO 7 ----------
    // Three friends share the cost of a bag of sugar. In whole FCFA (no cents),
    // how much does each person pay, and how many FCFA are left over?
    // Hint: in C#, dividing an int by an int gives an int. The % operator gives the remainder.
    public static int SharePerPerson(int totalFcfa, int people)
    {
        // TODO 7a: write this method.
        return 0;
    }

    public static int Leftover(int totalFcfa, int people)
    {
        // TODO 7b: write this method.
        return -1;
    }

    // ---------- TODO 8 ----------
    // A customer will wait patienceSeconds. Each frame of the game takes frameSeconds.
    // Return how many seconds of patience are left after this many frames, never below 0.
    // Time is a float (a number with a decimal point). Write float numbers with an f: 0.5f.
    // Hint: Math.Max(0f, ...)
    public static float SecondsLeft(float patienceSeconds, float frameSeconds, int frames)
    {
        // TODO 8: write this method.
        return -1f;
    }
}

public class Program
{
    public static void Main()
    {
        // ---------- The data (do not change) ----------
        // A List<Product> is like a JavaScript array that only holds Products.
        List<Product> products = new List<Product>
        {
            new Product(1, "Bread (loaf)", 600, new Dictionary<string, int> { { "NKW", 37 }, { "ML4", 0 }, { "CAV", 53 }, { "BAF", 16 } }),
            new Product(6, "Rice 50kg", 36005, new Dictionary<string, int> { { "NKW", 42 }, { "ML4", 3 }, { "CAV", 58 }, { "BAF", 21 } }),
            new Product(9, "Sugar 1kg", 760, new Dictionary<string, int> { { "NKW", 63 }, { "ML4", 26 }, { "CAV", 0 }, { "BAF", 42 } }),
            new Product(12, "Matches (box)", 100, new Dictionary<string, int> { { "NKW", 84 }, { "ML4", 47 }, { "CAV", 3 }, { "BAF", 63 } }),
            new Product(13, "Soap (bar)", 410, new Dictionary<string, int> { { "NKW", 31 }, { "ML4", 3 }, { "CAV", 47 }, { "BAF", 10 } }),
            new Product(14, "Palm Oil 1L", 1395, new Dictionary<string, int> { { "NKW", 3 }, { "ML4", 31 }, { "CAV", 84 }, { "BAF", 47 } }),
        };

        // A basket at the Nkwen branch: product id -> quantity.
        Dictionary<int, int> basket = new Dictionary<int, int> { { 9, 2 }, { 1, 3 }, { 14, 1 } };

        // ---------- Try it ----------
        Console.WriteLine($"Products: {products.Count}");
        try
        {
            Console.WriteLine(products[0].Label());
            Console.WriteLine($"Basket total: {Money.FormatFcfa(Shop.BasketTotal(products, basket))}");
            Product rice = Shop.FindProduct(products, 6);
            Console.WriteLine($"Rice 50kg at Limbe: {rice?.StockAt("LMB")}");
            Product missing = Shop.FindProduct(products, 99);
            Console.WriteLine($"Product 99: {missing?.Name ?? "(not found)"}");
            Console.WriteLine($"Sugar shared by 3: {Shop.SharePerPerson(760, 3)} FCFA each, {Shop.Leftover(760, 3)} FCFA left over");
            Console.WriteLine($"Patience after 300 frames of 0.02 s: {Shop.SecondsLeft(12f, 0.02f, 300)} s");
        }
        catch (Exception e)
        {
            Console.WriteLine($"The program stopped with {e.GetType().Name}: {e.Message}");
        }

        SelfCheck.Run(products, basket);
    }
}

// ======================= SELF-CHECK (do not edit below) =======================
public static class SelfCheck
{
    private static readonly List<string> Problems = new List<string>();

    private static void Check(string message, Func<bool> test)
    {
        try
        {
            if (!test()) Problems.Add(message);
        }
        catch (Exception e)
        {
            Problems.Add($"{message} (error: {e.GetType().Name})");
        }
    }

    public static void Run(List<Product> products, Dictionary<int, int> basket)
    {
        Check("Money.FormatFcfa(1500) should give \"1,500 FCFA\".", () => Money.FormatFcfa(1500) == "1,500 FCFA");
        Check("Money.FormatFcfa(100) should give \"100 FCFA\".", () => Money.FormatFcfa(100) == "100 FCFA");
        Check("Money.FormatFcfa(1234567) should give \"1,234,567 FCFA\".", () => Money.FormatFcfa(1234567) == "1,234,567 FCFA");
        Check("Money.FormatFcfa(-250) should give \"-250 FCFA\".", () => Money.FormatFcfa(-250) == "-250 FCFA");

        var bread = new Product(1, "Bread (loaf)", 600, new Dictionary<string, int> { { "NKW", 37 }, { "ML4", 0 } });
        Check("The Product constructor should copy id, name and price into the properties.", () => bread.Id == 1 && bread.Name == "Bread (loaf)" && bread.PriceFcfa == 600);
        Check("Label() should give \"Bread (loaf) (600 FCFA)\" for bread.", () => bread.Label() == "Bread (loaf) (600 FCFA)");
        Check("StockAt() should return the stock for a branch in the dictionary.", () => bread.StockAt("NKW") == 37 && bread.StockAt("ML4") == 0);
        Check("StockAt() should return 0 for a branch that is not in the dictionary (LMB).", () => bread.StockAt("LMB") == 0);

        Check("FindProduct() should return the product for an id that exists.", () => Shop.FindProduct(products, products[2].Id) == products[2]);
        Check("FindProduct() should return null for an id that does not exist.", () => Shop.FindProduct(products, 999) == null);

        Check("BasketTotal() should add price x quantity for every line.", () =>
        {
            int byHand = 0;
            foreach (KeyValuePair<int, int> line in basket)
            {
                foreach (Product p in products)
                {
                    if (p.Id == line.Key) byHand += p.PriceFcfa * line.Value;
                }
            }
            return byHand > 0 && Shop.BasketTotal(products, basket) == byHand;
        });
        Check("BasketTotal() should skip ids that are not in the products.", () => Shop.BasketTotal(products, new Dictionary<int, int> { { 999, 3 } }) == 0);
        Check("BasketTotal() of an empty basket should be 0.", () => Shop.BasketTotal(products, new Dictionary<int, int>()) == 0);

        int[][] shares = { new[] { 760, 3 }, new[] { 600, 4 }, new[] { 1395, 2 }, new[] { 410, 7 } };
        Check("SharePerPerson() x people + Leftover() should give back the total, in whole FCFA.", () =>
        {
            foreach (int[] s in shares)
            {
                int share = Shop.SharePerPerson(s[0], s[1]);
                int left = Shop.Leftover(s[0], s[1]);
                if (share * s[1] + left != s[0]) return false;
            }
            return true;
        });
        Check("Leftover() should always be smaller than the number of people (and never negative).", () =>
        {
            foreach (int[] s in shares)
            {
                int left = Shop.Leftover(s[0], s[1]);
                if (left < 0 || left >= s[1]) return false;
            }
            return true;
        });

        Check("SecondsLeft() should count down by frameSeconds for every frame.", () => Math.Abs(Shop.SecondsLeft(10f, 0.5f, 4) - 8f) < 0.001f && Math.Abs(Shop.SecondsLeft(12f, 0.25f, 0) - 12f) < 0.001f);
        Check("SecondsLeft() should never go below 0.", () => Shop.SecondsLeft(12f, 0.02f, 100000) == 0f);

        Console.WriteLine();
        if (Problems.Count == 0)
        {
            Console.WriteLine("Self-check passed: every TODO works.");
        }
        else
        {
            Console.WriteLine($"Self-check: {Problems.Count} problem(s) to fix:");
            foreach (string p in Problems) Console.WriteLine($" - {p}");
        }
    }
}
