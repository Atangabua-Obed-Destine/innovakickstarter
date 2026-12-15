# Game Data (Chapter 8, Market Rush)

Starter files for the lesson "Game Data: ScriptableObjects, Saved Scores & Live Nkwen Prices".
Copy the four files into `market-rush/Assets/Scripts/Data/`.

| File | What to do |
|---|---|
| `ProductData.cs` | TODO 1-2: the ScriptableObject for one product |
| `ProductList.cs` | TODO 3-5: classes that mirror the API's JSON |
| `PriceLoader.cs` | TODO 6-8b: fetch live prices, give up after 5 s, fall back to the shelf prices |
| `BestScore.cs` | TODO 9-10: the best day, saved with PlayerPrefs |

Until TODO 2 is done, Unity shows one red error: `'ProductData' does not contain a definition for 'priceFcfa'`
(in `PriceLoader.cs`). That is expected: it goes away when ProductData has its five fields.

## The six products (Nkwen ids and shelf prices from nkwen.json)
| id | displayName | priceFcfa |
|---|---|---|
| 1 | Bread (loaf) | 600 |
| 9 | Sugar 1kg | 760 |
| 13 | Soap (bar) | 410 |
| 14 | Palm Oil 1L | 1395 |
| 20 | Tomatoes 1kg | 820 |
| 7 | Maggi Cubes (pack) | 510 |

## Testing switches (add to the URL in the PriceLoader component, then REMOVE them)
- `?fail=503`: the API answers 503, as if it were down.
- `?delay=3000`: the API waits 3 seconds (3000 ms is the most it will wait). To see your timeout work,
  also set Timeout Seconds to 2 for that test, then set it back to 5.
