using TMPro;
using UnityEngine;

/// <summary>Shows the queue on screen. Put it on a Text (TMP) object.</summary>
public class SlowHud : MonoBehaviour
{
    private void Update()
    {
        TMP_Text label = GetComponent<TMP_Text>();
        SlowQueue queue = FindFirstObjectByType<SlowQueue>();
        label.text = "Waiting: " + queue.WaitingCount + "   Time: " + Time.time.ToString("0.0") + " s";
    }
}
