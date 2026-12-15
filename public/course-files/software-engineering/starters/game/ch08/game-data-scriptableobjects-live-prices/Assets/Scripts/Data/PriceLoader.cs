using System;
using System.Collections;
using System.Collections.Generic;
using TMPro;
using UnityEngine;
using UnityEngine.Networking;

/// <summary>Asks the Nkwen API for today's prices once, when the scene starts.
/// If the API fails, is slow, or sends something that is not our JSON, the game keeps the ProductData prices.</summary>
public class PriceLoader : MonoBehaviour
{
    [Tooltip("The one place the API address lives. Add ?fail=503 or ?delay=3000 only to test, then remove it.")]
    [SerializeField] private string url = "https://innovakickstarter.com/api/course/nkwen/products";

    [Tooltip("Give up after this many real seconds and play with the asset prices.")]
    [SerializeField] private float timeoutSeconds = 5f;

    [SerializeField] private TMP_Text statusText;

    // product id -> live price in FCFA
    private readonly Dictionary<int, int> livePrices = new Dictionary<int, int>();

    public bool IsDone { get; private set; }
    public bool IsLive { get; private set; }

    /// <summary>The live price when we have one, otherwise the shelf price in the asset.</summary>
    public int PriceOf(ProductData product)
    {
        // TODO 6: look the product's id up in livePrices (TryGetValue). Fall back to product.priceFcfa.
        return product.priceFcfa;
    }

    private IEnumerator Start()
    {
        if (statusText != null) statusText.text = "Prices: loading...";

        using (UnityWebRequest request = UnityWebRequest.Get(url))
        {
            UnityWebRequestAsyncOperation sending = request.SendWebRequest();

            // TODO 7: wait for the answer WITHOUT blocking, and give up after timeoutSeconds.
            //   - Work out the give-up time with Time.realtimeSinceStartup (real time: timeScale is 0 on the menu).
            //   - Loop while the request is not done: if it is past the give-up time, Abort() the request,
            //     log a warning, call Finish(false) and stop the coroutine (yield break).
            //     Otherwise wait one frame (yield return null).
            yield return sending; // remove this line when your loop is written

            // TODO 8: if request.result is not Success, log the status code and error, Finish(false), yield break.
            //         Otherwise call Finish(ReadPrices(...the response text...)).
            Finish(false);
        }
    }

    private bool ReadPrices(string json)
    {
        ProductList list;
        try
        {
            list = JsonUtility.FromJson<ProductList>(json);
        }
        catch (ArgumentException)
        {
            // Not JSON at all, for example a Wi-Fi login page.
            return false;
        }

        if (list == null || list.products == null) return false;

        // TODO 8b: copy each product's price into livePrices, keyed by its id.
        //          Ignore null products and prices of zero or less. Return true if at least one price was kept.
        return false;
    }

    private void Finish(bool live)
    {
        IsLive = live;
        IsDone = true;
        if (statusText != null) statusText.text = live ? "Prices: live" : "Prices: offline";
    }
}
