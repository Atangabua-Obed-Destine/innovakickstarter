using UnityEngine;

/// <summary>The best day's takings, saved on this device with PlayerPrefs.
/// Not secret and not safe from cheating: players can edit it. Fine for a high score, never for money or passwords.</summary>
public static class BestScore
{
    private const string Key = "marketrush.bestTakings";

    public static int Get()
    {
        // TODO 9: read the int saved under Key, or 0 if nothing has been saved yet.
        return 0;
    }

    /// <summary>Saves the takings if they beat the record. Returns true for a new best.</summary>
    public static bool Offer(int takings)
    {
        // TODO 10: if takings do not beat Get(), return false.
        //          Otherwise save them under Key, call PlayerPrefs.Save() and return true.
        return false;
    }
}
